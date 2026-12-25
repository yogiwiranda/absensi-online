<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\View;

class DocsController
{
    public function spec(): void
    {
        $path = dirname(__DIR__, 2) . "/absensi-openapi.json";
        if (!is_file($path)) {
            View::json(["success" => false, "message" => "Spesifikasi API tidak ditemukan"], 404);
            return;
        }

        $spec = json_decode((string) file_get_contents($path), true);
        if (!is_array($spec)) {
            View::json(["success" => false, "message" => "Spesifikasi API tidak valid"], 500);
            return;
        }

        View::json($spec);
    }
}
