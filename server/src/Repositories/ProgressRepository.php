<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class ProgressRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    public function save(int $userId, int $courseId, int $lessonId, int $positionSeconds, ?bool $completed): void
    {
        $existing = $this->find($userId, $lessonId);
        $completedValue = $completed === null ? (int) ($existing['completed'] ?? 0) : (int) $completed;
        // A completed lesson stays completed unless the client explicitly clears it.
        if ($existing && (int) $existing['completed'] === 1 && $completed === null) {
            $completedValue = 1;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO progress (user_id, course_id, lesson_id, position_seconds, completed, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP(6))
             ON DUPLICATE KEY UPDATE position_seconds = VALUES(position_seconds), completed = VALUES(completed), updated_at = CURRENT_TIMESTAMP(6)'
        );
        $stmt->execute([$userId, $courseId, $lessonId, $positionSeconds, $completedValue]);
    }

    public function find(int $userId, int $lessonId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM progress WHERE user_id = ? AND lesson_id = ?');
        $stmt->execute([$userId, $lessonId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'position_seconds' => (int) $row['position_seconds'],
            'completed' => (bool) $row['completed'],
            'updated_at' => $row['updated_at'],
        ];
    }

    /** @return array<int, array{lesson_id:int, position_seconds:int, completed:bool}> */
    public function forCourse(int $userId, int $courseId): array
    {
        $stmt = $this->pdo->prepare('SELECT lesson_id, position_seconds, completed FROM progress WHERE user_id = ? AND course_id = ?');
        $stmt->execute([$userId, $courseId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['lesson_id']] = [
                'position_seconds' => (int) $row['position_seconds'],
                'completed' => (bool) $row['completed'],
            ];
        }
        return $result;
    }

    /** The most recently touched lesson for a user in a course. */
    public function lastTouched(int $userId, int $courseId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT lesson_id, position_seconds, completed, updated_at FROM progress
             WHERE user_id = ? AND course_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1'
        );
        $stmt->execute([$userId, $courseId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'lesson_id' => (int) $row['lesson_id'],
            'position_seconds' => (int) $row['position_seconds'],
            'completed' => (bool) $row['completed'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
