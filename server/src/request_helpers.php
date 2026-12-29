<?php
declare(strict_types=1);

use App\Http\ApiException;
use App\Services\AuthService;

/** Small helpers that read the current request's user from the bearer token. */

function request_context(?AuthService $auth = null): void
{
    $GLOBALS['__klas_auth'] = $auth ?? AuthService::make();
}

function bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            if (strtolower((string) $key) === 'authorization') {
                $header = (string) $value;
                break;
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim((string) $header), $m)) {
        return $m[1];
    }
    return null;
}

/** @return array{id:int,name:string,email:string}|null */
function current_user(): ?array
{
    static $resolved = false;
    static $user = null;
    if (!$resolved) {
        $resolved = true;
        $user = $GLOBALS['__klas_auth']->userFromToken(bearer_token());
    }
    return $user;
}

function auth_user_id(): ?int
{
    $user = current_user();
    return $user === null ? null : (int) $user['id'];
}

function require_user_id(): int
{
    $id = auth_user_id();
    if ($id === null) {
        throw new ApiException(401, 'unauthenticated', 'Sign in to continue.');
    }
    return $id;
}
