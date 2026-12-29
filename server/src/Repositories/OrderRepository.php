<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class OrderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    public function create(int $userId, int $courseId, string $reference, int $amountPesewas, string $currency): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO orders (user_id, course_id, reference, amount_pesewas, currency) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $courseId, $reference, $amountPesewas, $currency]);
        return (int) $this->pdo->lastInsertId();
    }

    public function findByReference(string $reference): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE reference = ?');
        $stmt->execute([$reference]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    public function setAuthorizationUrl(int $orderId, string $url): void
    {
        $stmt = $this->pdo->prepare('UPDATE orders SET authorization_url = ? WHERE id = ?');
        $stmt->execute([$url, $orderId]);
    }

    public function markFailed(int $orderId): void
    {
        $stmt = $this->pdo->prepare("UPDATE orders SET status = 'failed' WHERE id = ? AND status = 'pending'");
        $stmt->execute([$orderId]);
    }

    public function markPaid(int $orderId): void
    {
        $stmt = $this->pdo->prepare("UPDATE orders SET status = 'paid', paid_at = NOW() WHERE id = ? AND status = 'pending'");
        $stmt->execute([$orderId]);
    }

    public function markRefunded(int $orderId): void
    {
        $stmt = $this->pdo->prepare("UPDATE orders SET status = 'refunded' WHERE id = ?");
        $stmt->execute([$orderId]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'course_id' => (int) $row['course_id'],
            'reference' => $row['reference'],
            'amount_pesewas' => (int) $row['amount_pesewas'],
            'currency' => $row['currency'],
            'status' => $row['status'],
            'authorization_url' => $row['authorization_url'],
        ];
    }
}
