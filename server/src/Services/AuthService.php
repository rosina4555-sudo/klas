<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\ApiException;
use App\Repositories\TokenRepository;
use App\Repositories\UserRepository;

final class AuthService
{
    private const TOKEN_DAYS = 30;

    public function __construct(
        private readonly UserRepository $users,
        private readonly TokenRepository $tokens
    ) {
    }

    public static function make(): self
    {
        return new self(UserRepository::make(), TokenRepository::make());
    }

    /** @return array{token:string, user:array{id:int,name:string,email:string}} */
    public function register(string $name, string $email, string $password): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));

        if ($name === '' || mb_strlen($name) > 120) {
            throw new ApiException(422, 'invalid_name', 'Enter your name.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new ApiException(422, 'invalid_email', 'Enter a valid email address.');
        }
        if (strlen($password) < 8) {
            throw new ApiException(422, 'weak_password', 'Use at least 8 characters for your password.');
        }
        if ($this->users->findByEmail($email)) {
            throw new ApiException(409, 'email_taken', 'An account with this email already exists. Sign in instead.');
        }

        $id = $this->users->create($name, $email, password_hash($password, PASSWORD_DEFAULT));
        return $this->session($this->users->findById($id));
    }

    /** @return array{token:string, user:array{id:int,name:string,email:string}} */
    public function login(string $email, string $password): array
    {
        $user = $this->users->findByEmail(strtolower(trim($email)));
        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new ApiException(401, 'invalid_credentials', 'Email or password is not correct. Try again.');
        }
        return $this->session($user);
    }

    public function logout(string $token): void
    {
        $this->tokens->delete(hash('sha256', $token));
    }

    /** @return array{id:int,name:string,email:string}|null */
    public function userFromToken(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        $userId = $this->tokens->findUserId(hash('sha256', $token));
        if ($userId === null) {
            return null;
        }
        $user = $this->users->findById($userId);
        return $user ? $this->publicUser($user) : null;
    }

    /** @param array<string, mixed> $user */
    private function session(array $user): array
    {
        $raw = bin2hex(random_bytes(32));
        $this->tokens->create(
            (int) $user['id'],
            hash('sha256', $raw),
            date('Y-m-d H:i:s', time() + self::TOKEN_DAYS * 86400)
        );
        return ['token' => $raw, 'user' => $this->publicUser($user)];
    }

    /** @param array<string, mixed> $user */
    private function publicUser(array $user): array
    {
        return ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email']];
    }
}
