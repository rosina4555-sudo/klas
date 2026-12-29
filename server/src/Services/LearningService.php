<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\ApiException;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\LessonFileRepository;
use App\Repositories\ProgressRepository;

final class LearningService
{
    private readonly LessonFileRepository $files;

    public function __construct(
        private readonly CourseRepository $courses,
        private readonly EnrollmentRepository $enrollments,
        private readonly ProgressRepository $progress,
        private readonly MediaService $media,
        ?LessonFileRepository $files = null
    ) {
        $this->files = $files ?? LessonFileRepository::make();
    }

    public static function make(): self
    {
        return new self(
            CourseRepository::make(),
            EnrollmentRepository::make(),
            ProgressRepository::make(),
            new MediaService(),
            LessonFileRepository::make()
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function catalogue(?string $query, ?string $category): array
    {
        $items = [];
        foreach ($this->courses->all() as $course) {
            if ($category !== null && $category !== '' && strcasecmp($course['category'], $category) !== 0) {
                continue;
            }
            if ($query !== null && $query !== '') {
                $haystack = mb_strtolower($course['title'] . ' ' . $course['subtitle'] . ' ' . $course['instructor_name'] . ' ' . $course['description']);
                if (!str_contains($haystack, mb_strtolower($query))) {
                    continue;
                }
            }
            $items[] = $this->card($course);
        }
        return $items;
    }

    /** @return array<int, string> */
    public function categories(): array
    {
        $categories = [];
        foreach ($this->courses->all() as $course) {
            if ($course['category'] !== '' && !in_array($course['category'], $categories, true)) {
                $categories[] = $course['category'];
            }
        }
        sort($categories);
        return $categories;
    }

    /** @return array<string, mixed> */
    public function courseDetail(string $slug, ?int $userId): array
    {
        $course = $this->courses->findBySlug($slug);
        if (!$course) {
            throw new ApiException(404, 'course_not_found', 'This course does not exist.');
        }
        $owned = $userId !== null && $this->enrollments->hasActive($userId, (int) $course['id']);

        return array_merge($this->card($course), [
            'description' => $course['description'],
            'instructor_bio' => $course['instructor_bio'],
            'outcomes' => $course['outcomes'],
            'requirements' => $course['requirements'],
            'curriculum' => $this->courses->curriculum((int) $course['id']),
            'owned' => $owned,
        ]);
    }

    /** @return array<string, mixed> */
    public function learningOverview(int $userId): array
    {
        $items = [];
        foreach ($this->enrollments->activeForUser($userId) as $enrollment) {
            $course = $this->courses->findById((int) $enrollment['course_id']);
            if (!$course) {
                continue;
            }
            $lessons = $this->courses->lessons((int) $course['id']);
            $progress = $this->progress->forCourse($userId, (int) $course['id']);
            $completed = 0;
            foreach ($lessons as $lesson) {
                if (!empty($progress[$lesson['id']]['completed'])) {
                    $completed++;
                }
            }

            $last = $this->progress->lastTouched($userId, (int) $course['id']);
            $continueLesson = $this->continueLesson($lessons, $last);
            $lastActivity = $last['updated_at'] ?? ($enrollment['enrolled_at'] ?? '');
            $dt = $lastActivity !== '' ? \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', (string) $lastActivity) : false;
            if ($dt === false) {
                $dt = $lastActivity !== '' ? new \DateTimeImmutable((string) $lastActivity) : null;
            }
            $sortTime = $dt ? (float) $dt->format('U.u') : 0.0;

            $items[] = [
                'course' => $this->card($course),
                'total_lessons' => count($lessons),
                'completed_lessons' => $completed,
                'continue_lesson' => $continueLesson ? [
                    'id' => $continueLesson['id'],
                    'title' => $continueLesson['title'],
                ] : null,
                'continue_position_seconds' => $continueLesson ? (int) ($progress[$continueLesson['id']]['position_seconds'] ?? 0) : 0,
                '_sort_time' => $sortTime,
            ];
        }

        usort($items, static fn (array $a, array $b): int => ($b['_sort_time'] <=> $a['_sort_time']) ?: ($b['course']['id'] <=> $a['course']['id']));
        foreach ($items as &$item) {
            unset($item['_sort_time']);
        }
        unset($item);

        return ['courses' => $items];
    }

    /** @return array<string, mixed> */
    public function playerCourse(int $userId, string $slug): array
    {
        $course = $this->courses->findBySlug($slug);
        if (!$course) {
            throw new ApiException(404, 'course_not_found', 'This course does not exist.');
        }
        if (!$this->enrollments->hasActive($userId, (int) $course['id'])) {
            throw new ApiException(403, 'not_enrolled', 'You do not own this course yet.');
        }

        $lessons = $this->courses->lessons((int) $course['id']);
        $progress = $this->progress->forCourse($userId, (int) $course['id']);
        $curriculum = $this->courses->curriculum((int) $course['id']);
        $total = 0;
        $completed = 0;
        foreach ($curriculum as &$module) {
            foreach ($module['lessons'] as &$lesson) {
                $p = $progress[$lesson['id']] ?? null;
                $lesson['position_seconds'] = $p['position_seconds'] ?? 0;
                $lesson['completed'] = $p['completed'] ?? false;
                $total++;
                if ($lesson['completed']) {
                    $completed++;
                }
            }
            unset($lesson);
        }
        unset($module);

        $last = $this->progress->lastTouched($userId, (int) $course['id']);
        $continueLesson = $this->continueLesson($lessons, $last);

        return [
            'course' => $this->card($course),
            'curriculum' => $curriculum,
            'total_lessons' => $total,
            'completed_lessons' => $completed,
            'continue_lesson' => $continueLesson ? [
                'id' => $continueLesson['id'],
                'title' => $continueLesson['title'],
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function lesson(int $lessonId, ?int $userId): array
    {
        $lesson = $this->courses->findLesson($lessonId);
        if (!$lesson) {
            throw new ApiException(404, 'lesson_not_found', 'This lesson does not exist.');
        }
        $enrolled = $userId !== null && $this->enrollments->hasActive($userId, $lesson['course_id']);
        if (!$lesson['is_preview'] && !$enrolled) {
            throw new ApiException(403, 'not_enrolled', 'You do not own this course yet.');
        }

        $media = $this->mediaPayload($lesson, $enrolled, $userId);
        $course = $this->courses->findById($lesson['course_id']);
        $lessons = $this->courses->lessons($lesson['course_id']);
        $index = 0;
        foreach ($lessons as $i => $item) {
            if ($item['id'] === $lesson['id']) {
                $index = $i;
                break;
            }
        }
        $prev = $lessons[$index - 1] ?? null;
        $next = $lessons[$index + 1] ?? null;
        if (!$enrolled) {
            if ($prev !== null && !$prev['is_preview']) {
                $prev = null;
            }
            if ($next !== null && !$next['is_preview']) {
                $next = null;
            }
        }
        $progress = $enrolled ? $this->progress->find($userId, $lesson['id']) : null;

        return [
            'lesson' => [
                'id' => $lesson['id'],
                'title' => $lesson['title'],
                'summary' => $lesson['summary'],
                'module_title' => $lesson['module_title'],
                'duration_seconds' => $lesson['duration_seconds'],
                'is_preview' => $lesson['is_preview'],
                'video_url' => $media['video_url'],
            ],
            'course' => [
                'slug' => $course['slug'],
                'title' => $course['title'],
                'price_pesewas' => $course['price_pesewas'],
                'currency' => $course['currency'],
            ],
            'prev_lesson' => $prev ? ['id' => $prev['id'], 'title' => $prev['title'], 'is_preview' => $prev['is_preview']] : null,
            'next_lesson' => $next ? ['id' => $next['id'], 'title' => $next['title'], 'is_preview' => $next['is_preview']] : null,
            'captions' => $media['captions'],
            'files' => $media['files'],
            'progress' => $progress ? [
                'position_seconds' => $progress['position_seconds'],
                'completed' => $progress['completed'],
            ] : ['position_seconds' => 0, 'completed' => false],
            'enrolled' => $enrolled,
        ];
    }

    /**
     * Fresh signed URLs for video, captions and lesson downloads.
     * Enforces the same access rules as the lesson itself; downloads are for buyers.
     *
     * @return array{video_url:string, captions:array<int, array<string, string>>, files:array<int, array<string, mixed>>}
     */
    public function lessonMedia(int $lessonId, ?int $userId): array
    {
        $lesson = $this->courses->findLesson($lessonId);
        if (!$lesson) {
            throw new ApiException(404, 'lesson_not_found', 'This lesson does not exist.');
        }
        $enrolled = $userId !== null && $this->enrollments->hasActive($userId, $lesson['course_id']);
        if (!$lesson['is_preview'] && !$enrolled) {
            throw new ApiException(403, 'not_enrolled', 'You do not own this course yet.');
        }
        return $this->mediaPayload($lesson, $enrolled, $userId);
    }

    public function saveProgress(int $userId, int $lessonId, int $positionSeconds, ?bool $completed): array
    {
        $lesson = $this->courses->findLesson($lessonId);
        if (!$lesson) {
            throw new ApiException(404, 'lesson_not_found', 'This lesson does not exist.');
        }
        if (!$this->enrollments->hasActive($userId, $lesson['course_id'])) {
            throw new ApiException(403, 'not_enrolled', 'You do not own this course yet.');
        }
        $position = max(0, min($positionSeconds, max(0, $lesson['duration_seconds'])));
        $this->progress->save($userId, $lesson['course_id'], $lessonId, $position, $completed);
        $saved = $this->progress->find($userId, $lessonId);
        return [
            'position_seconds' => $saved['position_seconds'] ?? $position,
            'completed' => $saved['completed'] ?? (bool) $completed,
        ];
    }

    /**
     * Last touched lesson, or the next lesson after it once that one is finished.
     *
     * @param array<int, array<string, mixed>> $lessons
     * @param array<string, mixed>|null $last
     * @return array<string, mixed>|null
     */
    private function continueLesson(array $lessons, ?array $last): ?array
    {
        if ($last === null) {
            return $lessons[0] ?? null;
        }
        foreach ($lessons as $i => $lesson) {
            if ($lesson['id'] === $last['lesson_id']) {
                if (!empty($last['completed'])) {
                    return $lessons[$i + 1] ?? $lesson;
                }
                return $lesson;
            }
        }
        return $lessons[0] ?? null;
    }

    /**
     * @param array<string, mixed> $lesson
     * @return array{video_url:string, captions:array<int, array<string, string>>, files:array<int, array<string, mixed>>}
     */
    private function mediaPayload(array $lesson, bool $enrolled, ?int $userId): array
    {
        $signedUser = $enrolled ? (int) $userId : 0;
        $captions = [];
        $files = [];
        foreach ($this->files->forLesson((int) $lesson['id']) as $file) {
            $url = $this->media->signedFileUrl((int) $file['id'], $signedUser);
            if ($file['kind'] === 'captions') {
                $captions[] = [
                    'url' => $url,
                    'label' => $file['title'],
                    'srclang' => $file['srclang'],
                ];
            } elseif ($enrolled) {
                $files[] = [
                    'id' => $file['id'],
                    'title' => $file['title'],
                    'url' => $url,
                ];
            }
        }

        return [
            'video_url' => $lesson['video_url'] !== '' ? $this->media->signedLessonUrl((int) $lesson['id'], $signedUser) : '',
            'captions' => $captions,
            'files' => $files,
        ];
    }

    /** @param array<string, mixed> $course */
    private function card(array $course): array
    {
        $lessons = $this->courses->lessons((int) $course['id']);
        $duration = array_sum(array_column($lessons, 'duration_seconds'));
        $previewId = null;
        foreach ($lessons as $lesson) {
            if ($lesson['is_preview']) {
                $previewId = $lesson['id'];
                break;
            }
        }
        return [
            'id' => $course['id'],
            'slug' => $course['slug'],
            'title' => $course['title'],
            'subtitle' => $course['subtitle'],
            'category' => $course['category'],
            'cover_path' => $course['cover_path'],
            'price_pesewas' => $course['price_pesewas'],
            'currency' => $course['currency'],
            'instructor_name' => $course['instructor_name'],
            'lesson_count' => count($lessons),
            'total_duration_seconds' => $duration,
            'preview_lesson_id' => $previewId,
        ];
    }
}
