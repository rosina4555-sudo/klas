<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class LessonFileRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    /** @return array<int, array<string, mixed>> */
    public function forLesson(int $lessonId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM lesson_files WHERE lesson_id = ? ORDER BY position ASC, id ASC'
        );
        $stmt->execute([$lessonId]);
        return array_map(fn (array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM lesson_files WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    public function add(int $courseId, int $lessonId, string $kind, string $title, string $fileName, string $srclang = 'en', int $position = 0): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO lesson_files (course_id, lesson_id, kind, title, file_name, srclang, position)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$courseId, $lessonId, $kind, $title, basename($fileName), $srclang, $position]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'course_id' => (int) $row['course_id'],
            'lesson_id' => (int) $row['lesson_id'],
            'kind' => $row['kind'],
            'title' => $row['title'],
            'file_name' => $row['file_name'],
            'srclang' => $row['srclang'],
            'position' => (int) $row['position'],
        ];
    }
}
