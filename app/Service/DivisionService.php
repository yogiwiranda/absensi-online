<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Division;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\DivisionRepository;

class DivisionService
{
    private DivisionRepository $repository;

    public function __construct(?PDO $pdo = null)
    {
        $this->repository = new DivisionRepository($pdo ?? Database::getConnection(Database::defaultEnv()));
    }

    /** @return Division[] */
    public function findAll(bool $activeOnly = false): array
    {
        return $this->repository->findAll($activeOnly);
    }

    public function findById(int $id): ?Division
    {
        return $this->repository->findById($id);
    }

    /** @param array<string,mixed> $input */
    public function create(array $input): Division
    {
        return $this->repository->create($this->validate($input));
    }

    /** @param array<string,mixed> $input */
    public function update(int $id, array $input): void
    {
        if ($this->repository->findById($id) === null) {
            throw new ValidationException("Divisi tidak ditemukan");
        }

        $this->repository->update($id, $this->validate($input, $id));
    }

    public function toggle(int $id): bool
    {
        $division = $this->repository->findById($id);
        if ($division === null) {
            throw new ValidationException("Divisi tidak ditemukan");
        }

        $newState = !$division->isActive;
        $this->repository->updateIsActive($id, $newState);

        return $newState;
    }

    public function delete(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new ValidationException("Divisi tidak ditemukan");
        }
        if ($this->repository->countEmployees($id) > 0) {
            throw new ValidationException("Divisi tidak dapat dihapus karena masih digunakan oleh karyawan");
        }

        $this->repository->deleteById($id);
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validate(array $input, ?int $exceptId = null): array
    {
        $name = trim((string) ($input["name"] ?? ""));

        if ($name === "") {
            throw new ValidationException("Nama divisi wajib diisi");
        }
        if (mb_strlen($name) > 80) {
            throw new ValidationException("Nama divisi maksimal 80 karakter");
        }
        if ($this->repository->nameTaken($name, $exceptId)) {
            throw new ValidationException("Nama divisi sudah digunakan");
        }

        return [
            "name" => $name,
            "is_active" => !empty($input["is_active"]),
        ];
    }
}
