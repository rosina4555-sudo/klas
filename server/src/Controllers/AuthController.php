<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\ApiException;
use App\Http\Router;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function register(Router $router): void
    {
        $router->post('/api/auth/register', fn () => $this->doRegister());
        $router->post('/api/auth/login', fn () => $this->doLogin());
        $router->post('/api/auth/logout', fn () => $this->doLogout());
        $router->get('/api/auth/me', fn () => $this->me());
    }

    private function doRegister(): void
    {
        $body = read_json_body();
        $session = $this->auth->register(
            (string) ($body['name'] ?? ''),
            (string) ($body['email'] ?? ''),
            (string) ($body['password'] ?? '')
        );
        json_response(201, $session);
    }

    private function doLogin(): void
    {
        $body = read_json_body();
        $session = $this->auth->login((string) ($body['email'] ?? ''), (string) ($body['password'] ?? ''));
        json_response(200, $session);
    }

    private function doLogout(): void
    {
        $token = bearer_token();
        if ($token !== null) {
            $this->auth->logout($token);
        }
        json_response(200, ['ok' => true]);
    }

    private function me(): void
    {
        $userId = auth_user_id();
        if ($userId === null) {
            throw new ApiException(401, 'unauthenticated', 'Sign in to continue.');
        }
        $user = $this->auth->userFromToken(bearer_token());
        json_response(200, ['user' => $user]);
    }
}
