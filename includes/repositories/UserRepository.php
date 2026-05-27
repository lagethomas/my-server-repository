<?php
declare(strict_types=1);

final class UserRepository
{
    public function findByLoginIdentity(string $identity): ?array
    {
        global $pdo;

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? OR username = ? LIMIT 1');
        $stmt->execute([$identity, $identity]);
        $user = $stmt->fetch();

        return $user ?: null;
    }
}
