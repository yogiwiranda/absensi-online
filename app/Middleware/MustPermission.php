<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Middleware;

use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class MustPermission implements Middleware
{
    public function __construct(private readonly string $permissionKey)
    {
    }

    public function before(): void
    {
        $user = (new SessionService())->current();
        if ($user === null) {
            View::redirect("/login");
            return;
        }

        if (!(new PermissionService())->userHas($user, $this->permissionKey)) {
            View::renderError(403, "Anda tidak memiliki izin untuk mengakses halaman ini.");
        }
    }
}
