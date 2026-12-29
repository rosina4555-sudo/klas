<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\ApiException;
use App\Http\Router;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\LessonFileRepository;
use App\Repositories\ProgressRepository;
use App\Services\LearningService;
use App\Services\MediaService;

final class LearnController
{
    private readonly LessonFileRepository $files;

    public function __construct(
        private readonly LearningService $learning,
        private readonly MediaService $media,
        private readonly CourseRepository $courses,
        private readonly EnrollmentRepository $enrollments,
        private readonly ProgressRepository $progress,
        ?LessonFileRepository $files = null
    ) {
        $this->files = $files ?? LessonFileRepository::make();
    }

    public function register(Router $router): void
    {
        $router->get('/api/me/learning', fn () => $this->overview());
        $router->get('/api/me/courses/{slug}', fn (array $p) => $this->player(require_user_id(), rawurldecode($p['slug'])));
        $router->get('/api/lessons/{id}', fn (array $p) => $this->lesson((int) $p['id'], auth_user_id()));
        $router->post('/api/lessons/{id}/media', fn (array $p) => $this->issueMedia((int) $p['id'], auth_user_id()));
        $router->get('/api/media/lessons/{id}', fn (array $p) => $this->streamMedia((int) $p['id']));
        $router->get('/api/media/files/{id}', fn (array $p) => $this->streamLessonFile((int) $p['id']));
        $router->put('/api/progress/{id}', fn (array $p) => $this->saveProgress(require_user_id(), (int) $p['id']));
    }

    private function overview(): void
    {
        json_response(200, $this->learning->learningOverview(require_user_id()));
    }

    private function player(int $userId, string $slug): void
    {
        json_response(200, $this->learning->playerCourse($userId, $slug));
    }

    private function lesson(int $lessonId, ?int $userId): void
    {
        json_response(200, $this->learning->lesson($lessonId, $userId));
    }

    /** Issues fresh short-lived signed URLs for a lesson's video, captions and downloads. */
    private function issueMedia(int $lessonId, ?int $userId): void
    {
        json_response(200, $this->learning->lessonMedia($lessonId, $userId));
    }

    /** Serves video only when the signed URL is valid and enrollment allows it. */
    private function streamMedia(int $lessonId): void
    {
        $userId = (int) ($_GET['user'] ?? 0);
        $expires = (int) ($_GET['expires'] ?? 0);
        $sig = (string) ($_GET['sig'] ?? '');
        $this->media->verify($lessonId, $userId, $expires, $sig);

        $lesson = $this->courses->findLesson($lessonId);
        if (!$lesson) {
            throw new ApiException(404, 'lesson_not_found', 'This lesson does not exist.');
        }
        $this->assertMediaAccess($lesson, $userId, false);

        // A local file in storage/media takes priority over the external URL in the database.
        $localName = basename(parse_url($lesson['video_url'], PHP_URL_PATH) ?: '');
        if ($localName !== '' && $localName !== '.') {
            $localFile = config('media_dir') . '/' . $localName;
            if (is_file($localFile)) {
                $ext = strtolower(pathinfo($localFile, PATHINFO_EXTENSION));
                $mime = $ext === 'webm' ? 'video/webm' : ($ext === 'mp4' ? 'video/mp4' : 'application/octet-stream');
                $this->streamLocalFile($localFile, $mime, false);
                return;
            }
        }
        $videoUrl = (string) $lesson['video_url'];
        if ($videoUrl !== '' && (str_starts_with($videoUrl, 'https://') || str_starts_with($videoUrl, 'http://'))) {
            header('Location: ' . $videoUrl, true, 302);
            exit;
        }
        throw new ApiException(404, 'no_media', 'This lesson video is not available right now.');
    }

    /** Serves captions and downloadable files from private storage behind a signed URL and access check. */
    private function streamLessonFile(int $fileId): void
    {
        $userId = (int) ($_GET['user'] ?? 0);
        $expires = (int) ($_GET['expires'] ?? 0);
        $sig = (string) ($_GET['sig'] ?? '');
        $this->media->verifyFile($fileId, $userId, $expires, $sig);

        $file = $this->files->find($fileId);
        if (!$file) {
            throw new ApiException(404, 'file_not_found', 'This file does not exist.');
        }
        $lesson = $this->courses->findLesson((int) $file['lesson_id']);
        if (!$lesson) {
            throw new ApiException(404, 'lesson_not_found', 'This lesson does not exist.');
        }
        $this->assertMediaAccess($lesson, $userId, $file['kind'] === 'download');

        $path = config('media_dir') . '/' . basename($file['file_name']);
        if (!is_file($path)) {
            throw new ApiException(404, 'no_media', 'This file is not available right now.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'vtt' => 'text/vtt; charset=utf-8',
            'csv' => 'text/csv; charset=utf-8',
            'txt' => 'text/plain; charset=utf-8',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file['file_name'])) ?: 'download';
        $this->streamLocalFile($path, $mime, $file['kind'] === 'download', $safeName);
    }

    private function assertMediaAccess(array $lesson, int $userId, bool $buyersOnly): void
    {
        if (!$buyersOnly && $lesson['is_preview']) {
            return;
        }
        if ($userId <= 0 || !$this->enrollments->hasActive($userId, (int) $lesson['course_id'])) {
            throw new ApiException(403, 'not_enrolled', 'You do not own this course yet.');
        }
    }

    private function streamLocalFile(string $path, string $contentType, bool $attachment, string $fileName = ''): void
    {
        $size = filesize($path);
        $start = 0;
        $end = $size - 1;
        $partial = false;

        if (!$attachment && isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
            $partial = true;
            if ($m[1] !== '') {
                $start = (int) $m[1];
            }
            if ($m[2] !== '') {
                $end = min((int) $m[2], $size - 1);
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
        }

        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . $contentType);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        if ($partial) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        if ($attachment) {
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
        }
        header('Cache-Control: private, max-age=0, no-store');

        $handle = fopen($path, 'rb');
        fseek($handle, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, (int) min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($handle);
        exit;
    }

    private function saveProgress(int $userId, int $lessonId): void
    {
        $body = read_json_body();
        $position = (int) ($body['position_seconds'] ?? 0);
        $completed = array_key_exists('completed', $body) ? (bool) $body['completed'] : null;
        json_response(200, $this->learning->saveProgress($userId, $lessonId, $position, $completed));
    }
}
