<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Middleware;

use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class MustLogin implements Middleware
{
    public function before(): void
    {
        $sessionService = new SessionService();
        if ($sessionService->current() === null) {
            View::redirect("/login");
        }
    }
}
