<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Model\UserCreateRequest;
use Programmerkeren\AbsensiOnline\Model\UserRegisterRequest;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;

class UserService
{
    private PDO $pdo;
    private UserRepository $repository;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new UserRepository($this->pdo);
    }

    /** @return User[] */
    public function listAll(?PDO $pdo = null): array
    {
        return (new UserRepository($pdo ?? Database::getConnection(Database::defaultEnv())))->findAll();
    }

    private function validateEmail(string $email): string
    {
        $email = trim($email);
        if ($email === "") {
            throw new ValidationException("Email wajib diisi");
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException("Format email tidak valid");
        }

        return $email;
    }

    public function register(UserRegisterRequest $request): User
    {
        $name = trim($request->name);
        $email = $this->validateEmail($request->email);

        if ($name === "") {
            throw new ValidationException("Nama wajib diisi");
        }
        if (strlen($request->password) < 6) {
            throw new ValidationException("Password minimal 6 karakter");
        }
        if ($this->repository->isEmailTaken($email)) {
            throw new ValidationException("Email sudah terdaftar");
        }

        return $this->createUserWithEmployee(
            $name,
            $email,
            $request->password,
            "user",
            false,
            $request->nip,
            $request->category,
            $request->divisionId,
            $request->position,
            $request->phone,
            $request->joinDate
        );
    }

    private function createUserWithEmployee(
        string $name,
        string $email,
        string $password,
        string $role,
        bool $isActive,
        string $nip,
        string $category,
        string $divisionId,
        string $position,
        string $phone,
        string $joinDate
    ): User {
        $this->pdo->beginTransaction();
        try {
            $user = $this->repository->create(
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $isActive
            );
            (new EmployeeService($this->pdo))->create([
                "name" => $name,
                "nip" => $nip,
                "category" => $category,
                "division_id" => $divisionId,
                "position" => $position,
                "phone" => $phone,
                "join_date" => $joinDate,
                "user_id" => (string) $user->id,
                "is_active" => $isActive,
            ]);
            $this->pdo->commit();

            return $user;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function login(string $email, string $password): User
    {
        $user = $this->repository->findByEmail(trim($email));

        if ($user === null || !password_verify($password, $user->password)) {
            throw new ValidationException("Email atau password salah");
        }
        if (!$user->isActive) {
            throw new ValidationException("Akun nonaktif. Hubungi admin untuk aktivasi.");
        }

        return $user;
    }

    public function createByAdmin(UserCreateRequest $request): User
    {
        $name = trim($request->name);
        $email = $this->validateEmail($request->email);

        if ($name === "") {
            throw new ValidationException("Nama wajib diisi");
        }
        if (strlen($request->password) < 6) {
            throw new ValidationException("Password minimal 6 karakter");
        }
        if (!in_array($request->role, ["superadmin", "admin", "user"], true)) {
            throw new ValidationException("Role tidak valid");
        }
        if ($this->repository->isEmailTaken($email)) {
            throw new ValidationException("Email sudah terdaftar");
        }

        return $this->createUserWithEmployee(
            $name,
            $email,
            $request->password,
            $request->role,
            $request->isActive,
            $request->nip,
            $request->category,
            $request->divisionId,
            $request->position,
            $request->phone,
            $request->joinDate
        );
    }

    public function changePassword(int $userId, string $oldPassword, string $newPassword): void
    {
        $user = $this->repository->findById($userId);
        if ($user === null) {
            throw new ValidationException("User tidak ditemukan");
        }
        if (!password_verify($oldPassword, $user->password)) {
            throw new ValidationException("Password lama salah");
        }
        if (strlen($newPassword) < 6) {
            throw new ValidationException("Password baru minimal 6 karakter");
        }

        $this->repository->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));
    }

    public function changeProfile(int $userId, string $name, string $email): void
    {
        $user = $this->repository->findById($userId);
        if ($user === null) {
            throw new ValidationException("User tidak ditemukan");
        }
        if (trim($name) === "") {
            throw new ValidationException("Nama wajib diisi");
        }
        $email = $this->validateEmail($email);
        if ($this->repository->isEmailTaken($email, $userId)) {
            throw new ValidationException("Email sudah terdaftar");
        }

        $this->repository->updateNameEmail($userId, trim($name), $email);
    }

    public function updateRole(int $actorId, int $userId, string $role): void
    {
        $target = $this->repository->findById($userId);
        if ($target === null) {
            throw new ValidationException("User tidak ditemukan");
        }
        if ($actorId === $userId) {
            throw new ValidationException("Tidak dapat mengubah role akun sendiri");
        }
        if ($target->role === "superadmin" && $role !== "superadmin") {
            throw new ValidationException("Role superadmin tidak dapat diturunkan");
        }
        if (!in_array($role, ["superadmin", "admin", "user"], true)) {
            throw new ValidationException("Role tidak valid");
        }

        $this->repository->updateRole($userId, $role);
    }

    public function toggleActive(int $actorId, int $userId): bool
    {
        $target = $this->repository->findById($userId);
        if ($target === null) {
            throw new ValidationException("User tidak ditemukan");
        }
        if ($actorId === $userId) {
            throw new ValidationException("Tidak dapat mengubah status akun sendiri");
        }
        if ($target->role === "superadmin" && $target->isActive) {
            throw new ValidationException("Superadmin aktif tidak dapat dinonaktifkan");
        }

        $newState = !$target->isActive;
        if ($newState === false && $target->role === "superadmin" && $this->repository->countActiveSuperadmins($userId) < 1) {
            throw new ValidationException("Minimal harus ada 1 superadmin aktif");
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->updateIsActive($userId, $newState);
            $this->pdo->prepare("UPDATE employees SET is_active = ? WHERE user_id = ?")
                ->execute([$newState ? 1 : 0, $userId]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $newState;
    }

    public function delete(int $actorId, int $userId): void
    {
        $target = $this->repository->findById($userId);
        if ($target === null) {
            throw new ValidationException("User tidak ditemukan");
        }
        if ($actorId === $userId) {
            throw new ValidationException("Tidak dapat menghapus akun sendiri");
        }
        if ($target->role === "superadmin") {
            throw new ValidationException("Superadmin tidak dapat dihapus");
        }

        $this->repository->deleteById($userId);
    }
}
