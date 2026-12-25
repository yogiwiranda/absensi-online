<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Middleware;

interface Middleware
{
    public function before(): void;
}
