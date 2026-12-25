<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\WageService;

class WageController extends ApiController
{
    public function index(): void
    {
        $activeOnly = ($_GET["active_only"] ?? "") === "1";
        $wages = (new WageService($this->pdo))->findAll($activeOnly);

        $this->success(array_map(fn ($wage) => $this->wage($wage), $wages));
    }

    public function store(): void
    {
        $input = $this->input();
        if ($input === null) {
            return;
        }

        try {
            $wage = (new WageService($this->pdo))->create($input, $this->currentUser()->id);
            $this->success($this->wage($wage), 201, "Upah berhasil dibuat");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
