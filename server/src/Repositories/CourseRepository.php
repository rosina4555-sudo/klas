<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class CourseRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT * FROM courses ORDER BY id ASC')->fetchAll();
        return array_map(fn (array $row) => $this->hydrate($row), $rows);
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM courses WHERE slug = ?');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM courses WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    /** @return array<int, array<string, mixed>> modules with lessons */
    public function curriculum(int $courseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM modules WHERE course_id = ? ORDER BY position ASC, id ASC');
        $stmt->execute([$courseId]);
        $modules = $stmt->fetchAll();

        $lessonStmt = $this->pdo->prepare('SELECT * FROM lessons WHERE course_id = ? ORDER BY position ASC, id ASC');
        $lessonStmt->execute([$courseId]);
        $lessons = $lessonStmt->fetchAll();

        $byModule = [];
        foreach ($lessons as $lesson) {
            $byModule[(int) $lesson['module_id']][] = [
                'id' => (int) $lesson['id'],
                'title' => $lesson['title'],
                'summary' => $lesson['summary'],
                'duration_seconds' => (int) $lesson['duration_seconds'],
                'is_preview' => (bool) $lesson['is_preview'],
                'position' => (int) $lesson['position'],
            ];
        }

        return array_map(static function (array $module) use ($byModule): array {
            $id = (int) $module['id'];
            return [
                'id' => $id,
                'title' => $module['title'],
                'lessons' => $byModule[$id] ?? [],
            ];
        }, $modules);
    }

    /** @return array<int, array<string, mixed>> flat lessons in order */
    public function lessons(int $courseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM lessons WHERE course_id = ? ORDER BY position ASC, id ASC');
        $stmt->execute([$courseId]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'course_id' => (int) $row['course_id'],
            'module_id' => (int) $row['module_id'],
            'title' => $row['title'],
            'summary' => $row['summary'],
            'duration_seconds' => (int) $row['duration_seconds'],
            'video_url' => $row['video_url'],
            'is_preview' => (bool) $row['is_preview'],
            'position' => (int) $row['position'],
        ], $stmt->fetchAll());
    }

    public function findLesson(int $lessonId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.*, m.title AS module_title FROM lessons l
             JOIN modules m ON m.id = l.module_id WHERE l.id = ?'
        );
        $stmt->execute([$lessonId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'course_id' => (int) $row['course_id'],
            'module_id' => (int) $row['module_id'],
            'module_title' => $row['module_title'],
            'title' => $row['title'],
            'summary' => $row['summary'],
            'duration_seconds' => (int) $row['duration_seconds'],
            'video_url' => $row['video_url'],
            'is_preview' => (bool) $row['is_preview'],
            'position' => (int) $row['position'],
        ];
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'subtitle' => $row['subtitle'],
            'description' => $row['description'],
            'category' => $row['category'],
            'cover_path' => $row['cover_path'],
            'price_pesewas' => (int) $row['price_pesewas'],
            'currency' => $row['currency'],
            'instructor_name' => $row['instructor_name'],
            'instructor_bio' => $row['instructor_bio'],
            'outcomes' => json_decode($row['outcomes_json'], true) ?: [],
            'requirements' => json_decode($row['requirements_json'], true) ?: [],
        ];
    }
}
