<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Http\ApiException;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\OrderRepository;
use PDO;
use Throwable;

final class OrderService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CourseRepository $courses,
        private readonly OrderRepository $orders,
        private readonly EnrollmentRepository $enrollments,
        private readonly PaystackService $paystack
    ) {
    }

    public static function make(): self
    {
        return new self(
            Database::pdo(),
            CourseRepository::make(),
            OrderRepository::make(),
            EnrollmentRepository::make(),
            new PaystackService()
        );
    }

    /**
     * Creates a pending order with the price read from the database,
     * then initialises the payment with Paystack.
     *
     * @param array{id:int,email:string} $user
     * @return array{reference:string,status:string,mode:string,authorization_url:string,payment_method:string}
     */
    public function initialize(array $user, string $slug, string $paymentMethod = 'card'): array
    {
        if (!in_array($paymentMethod, ['card', 'mobile_money'], true)) {
            throw new ApiException(422, 'invalid_payment_method', 'Choose card or mobile money to pay.');
        }
        $course = $this->courses->findBySlug($slug);
        if (!$course) {
            throw new ApiException(404, 'course_not_found', 'This course does not exist.');
        }
        if ($this->enrollments->hasActive((int) $user['id'], (int) $course['id'])) {
            throw new ApiException(409, 'already_owned', 'You already own this course. Go to My learning to start it.');
        }

        $reference = 'KL-' . strtoupper(bin2hex(random_bytes(6)));
        $orderId = $this->orders->create(
            (int) $user['id'],
            (int) $course['id'],
            $reference,
            (int) $course['price_pesewas'],
            $course['currency']
        );

        if (!$this->paystack->enabled()) {
            return [
                'reference' => $reference,
                'status' => 'pending',
                'mode' => 'test',
                'authorization_url' => '',
                'payment_method' => $paymentMethod,
            ];
        }

        try {
            $init = $this->paystack->initialize(
                $user['email'],
                (int) $course['price_pesewas'],
                $course['currency'],
                $reference,
                config('app_url') . '/payment/confirm?reference=' . $reference,
                [$paymentMethod]
            );
        } catch (Throwable $e) {
            $this->orders->markFailed($orderId);
            throw new ApiException(502, 'payment_unavailable', 'Could not start the payment. Try again in a moment.');
        }

        $this->orders->setAuthorizationUrl($orderId, (string) $init['authorization_url']);
        return [
            'reference' => $reference,
            'status' => 'pending',
            'mode' => 'paystack',
            'authorization_url' => (string) $init['authorization_url'],
            'payment_method' => $paymentMethod,
        ];
    }

    /** @return array<string, mixed> */
    public function status(int $userId, string $reference): array
    {
        $order = $this->orders->findByReference($reference);
        if (!$order || $order['user_id'] !== $userId) {
            throw new ApiException(404, 'order_not_found', 'This order does not exist.');
        }

        // The redirect back is not proof. Ask Paystack directly while the order is pending.
        if ($order['status'] === 'pending' && $this->paystack->enabled()) {
            try {
                $transaction = $this->paystack->verify($reference);
                if ($transaction !== null && ($transaction['status'] ?? '') === 'success') {
                    $this->settle($order, $transaction);
                }
            } catch (Throwable $e) {
                // Keep the order pending; the webhook or the next poll will settle it.
            }
        }

        $fresh = $this->orders->findByReference($reference);
        $course = $this->courses->findById($fresh['course_id']);
        return [
            'reference' => $fresh['reference'],
            'status' => $fresh['status'],
            'amount_pesewas' => $fresh['amount_pesewas'],
            'currency' => $fresh['currency'],
            'course' => $course ? ['slug' => $course['slug'], 'title' => $course['title']] : null,
        ];
    }

    /**
     * Test-mode confirmation. Only works when no Paystack key is configured.
     *
     * @return array<string, mixed>
     */
    public function testConfirm(int $userId, string $reference): array
    {
        if ($this->paystack->enabled()) {
            throw new ApiException(403, 'test_mode_disabled', 'Test confirmation is off. Paystack confirms real payments.');
        }
        $order = $this->orders->findByReference($reference);
        if (!$order || $order['user_id'] !== $userId) {
            throw new ApiException(404, 'order_not_found', 'This order does not exist.');
        }
        $this->settle($order, [
            'status' => 'success',
            'amount' => $order['amount_pesewas'],
            'currency' => $order['currency'],
            'reference' => $order['reference'],
        ]);
        return $this->status($userId, $reference);
    }

    /**
     * Handles a verified Paystack webhook event.
     *
     * @param array<string, mixed> $event
     */
    public function handleWebhookEvent(array $event): void
    {
        $type = (string) ($event['event'] ?? '');
        $data = $event['data'] ?? [];
        if (!is_array($data)) {
            return;
        }

        if ($type === 'charge.success') {
            $reference = (string) ($data['reference'] ?? '');
            $order = $this->orders->findByReference($reference);
            if ($order) {
                $this->settle($order, $data);
            }
            return;
        }

        if ($type === 'refund.processed') {
            $transaction = $data['transaction'] ?? $data;
            $reference = (string) ($transaction['reference'] ?? ($data['reference'] ?? ''));
            if ($reference !== '') {
                $order = $this->orders->findByReference($reference);
                if ($order) {
                    $this->refund($reference);
                }
            }
        }
    }

    /**
     * Checks status, amount, currency and reference before granting access.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $transaction
     */
    private function settle(array $order, array $transaction): void
    {
        $ok = ($transaction['status'] ?? '') === 'success'
            && (int) ($transaction['amount'] ?? -1) === (int) $order['amount_pesewas']
            && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $order['currency'])
            && (string) ($transaction['reference'] ?? '') === (string) $order['reference'];

        if (!$ok) {
            $this->orders->markFailed((int) $order['id']);
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$order['id']]);
            $locked = $stmt->fetch();

            // Idempotent: a repeated webhook or poll never creates a second enrollment.
            if ($locked && $locked['status'] === 'pending') {
                $this->orders->markPaid((int) $locked['id']);
                $this->enrollments->grant((int) $locked['user_id'], (int) $locked['course_id'], (int) $locked['id']);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Refunds keep the order history and revoke access. */
    public function refund(string $reference): void
    {
        $order = $this->orders->findByReference($reference);
        if (!$order) {
            throw new ApiException(404, 'order_not_found', 'This order does not exist.');
        }
        if ($order['status'] === 'refunded') {
            return;
        }
        $this->pdo->beginTransaction();
        try {
            $this->orders->markRefunded((int) $order['id']);
            $this->enrollments->revokeForOrder((int) $order['id']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
