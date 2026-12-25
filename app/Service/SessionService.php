<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Repository\SessionRepository;

class SessionService
{
    private SessionRepository $repository;

    public function __construct(?PDO $pdo = null)
    {
        $this->repository = new SessionRepository($pdo ?? Database::getConnection(Database::defaultEnv()));
    }

    public function create(int $userId): string
    {
        $sessionId = bin2hex(random_bytes(32));
        $this->repository->save($sessionId, $userId, time() + SESSION_DURATION);

        setcookie(SESSION_COOKIE, $sessionId, [
            "expires" => time() + SESSION_DURATION,
            "path" => "/",
            "secure" => false,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        $_COOKIE[SESSION_COOKIE] = $sessionId;

        return $sessionId;
    }

    public function current(): ?User
    {
        $sessionId = $_COOKIE[SESSION_COOKIE] ?? null;
        if ($sessionId === null || $sessionId === "") {
            return null;
        }

        $user = $this->repository->findUserBySessionId($sessionId);

        return ($user !== null && $user->isActive) ? $user : null;
    }

    public function findByToken(string $token): ?User
    {
        if ($token === "") {
            return null;
        }

        return $this->repository->findUserBySessionId($token);
    }

    public function destroyById(string $sessionId): void
    {
        if ($sessionId !== "") {
            $this->repository->deleteById($sessionId);
        }
    }

    public function destroy(): void
    {
        $sessionId = $_COOKIE[SESSION_COOKIE] ?? null;
        if ($sessionId !== null) {
            $this->repository->deleteById($sessionId);
        }

        setcookie(SESSION_COOKIE, "", [
            "expires" => time() - 3600,
            "path" => "/",
            "secure" => false,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        unset($_COOKIE[SESSION_COOKIE]);
    }
}
