<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\ApiException;
use App\Http\Router;
use App\Services\OrderService;
use App\Services\PaystackService;

final class OrderController
{
    public function __construct(private readonly OrderService $orders, private readonly PaystackService $paystack)
    {
    }

    public function register(Router $router): void
    {
        $router->post('/api/orders', fn () => $this->create());
        $router->get('/api/orders/{reference}', fn (array $p) => $this->show($p['reference']));
        $router->post('/api/orders/{reference}/test-confirm', fn (array $p) => $this->testConfirm($p['reference']));
        $router->post('/api/webhook/paystack', fn () => $this->webhook());
    }

    private function create(): void
    {
        $userId = require_user_id();
        $body = read_json_body();
        $slug = trim((string) ($body['course_slug'] ?? ''));
        if ($slug === '') {
            throw new ApiException(422, 'missing_course', 'Choose a course to buy.');
        }
        $paymentMethod = isset($body['payment_method']) ? (string) $body['payment_method'] : 'card';
        $result = $this->orders->initialize(
            ['id' => $userId, 'email' => (string) current_user()['email']],
            $slug,
            $paymentMethod
        );
        json_response(201, $result);
    }

    private function show(string $reference): void
    {
        $userId = require_user_id();
        json_response(200, ['order' => $this->orders->status($userId, $reference)]);
    }

    private function testConfirm(string $reference): void
    {
        $userId = require_user_id();
        json_response(200, ['order' => $this->orders->testConfirm($userId, $reference)]);
    }

    private function webhook(): void
    {
        $raw = (string) file_get_contents('php://input');
        $signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
        if (!$this->paystack->validSignature($raw, $signature)) {
            json_response(401, ['error' => ['code' => 'invalid_signature', 'message' => 'Webhook signature is not valid.']]);
        }
        $event = json_decode($raw, true);
        if (is_array($event)) {
            $this->orders->handleWebhookEvent($event);
        }
        json_response(200, ['ok' => true]);
    }
}
