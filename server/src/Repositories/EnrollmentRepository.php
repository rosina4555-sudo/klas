<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class EnrollmentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    public function hasActive(int $userId, int $courseId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ? AND revoked_at IS NULL LIMIT 1'
        );
        $stmt->execute([$userId, $courseId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Idempotent: the unique key on (user_id, course_id) keeps one enrollment row.
     * A revoked enrollment (from a refund) becomes active again after a new payment.
     */
    public function grant(int $userId, int $courseId, int $orderId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO enrollments (user_id, course_id, order_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE order_id = VALUES(order_id), revoked_at = NULL'
        );
        $stmt->execute([$userId, $courseId, $orderId]);
    }

    public function revokeForOrder(int $orderId): void
    {
        $stmt = $this->pdo->prepare('UPDATE enrollments SET revoked_at = NOW() WHERE order_id = ? AND revoked_at IS NULL');
        $stmt->execute([$orderId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function activeForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.course_id, e.created_at AS enrolled_at FROM enrollments e
             WHERE e.user_id = ? AND e.revoked_at IS NULL ORDER BY e.created_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
