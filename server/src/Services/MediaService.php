<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\ApiException;

/** Short-lived signed URLs for lesson video, captions and downloadable files. */
final class MediaService
{
    private const TTL_SECONDS = 900;

    public function signedLessonUrl(int $lessonId, int $userId): string
    {
        return $this->url('/api/media/lessons/' . $lessonId, "lesson:$lessonId", $userId);
    }

    public function signedFileUrl(int $fileId, int $userId): string
    {
        return $this->url('/api/media/files/' . $fileId, "file:$fileId", $userId);
    }

    public function verify(int $lessonId, int $userId, int $expires, string $sig): void
    {
        $this->check("lesson:$lessonId", $userId, $expires, $sig);
    }

    public function verifyFile(int $fileId, int $userId, int $expires, string $sig): void
    {
        $this->check("file:$fileId", $userId, $expires, $sig);
    }

    private function url(string $base, string $scope, int $userId): string
    {
        $expires = time() + self::TTL_SECONDS;
        $sig = $this->sign($scope, $userId, $expires);
        return $base
            . '?user=' . $userId
            . '&expires=' . $expires
            . '&sig=' . $sig;
    }

    private function check(string $scope, int $userId, int $expires, string $sig): void
    {
        if ($expires < time()) {
            throw new ApiException(403, 'url_expired', 'This media link has expired. Reload the page to get a fresh link.');
        }
        if (!hash_equals($this->sign($scope, $userId, $expires), $sig)) {
            throw new ApiException(403, 'invalid_signature', 'This media link is not valid.');
        }
    }

    private function sign(string $scope, int $userId, int $expires): string
    {
        return hash_hmac('sha256', "$scope:$userId:$expires", (string) config('app_key'));
    }
}
