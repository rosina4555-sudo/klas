<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class TokenRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function make(): self
    {
        return new self(Database::pdo());
    }

    public function create(int $userId, string $tokenHash, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO auth_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $tokenHash, $expiresAt]);
    }

    public function findUserId(string $tokenHash): ?int
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM auth_tokens WHERE token_hash = ? AND expires_at > NOW()');
        $stmt->execute([$tokenHash]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function delete(string $tokenHash): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM auth_tokens WHERE token_hash = ?');
        $stmt->execute([$tokenHash]);
    }
}
