<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Service\BrandingService;

class FaviconController
{
    public function show(): void
    {
        try {
            $favicon = (new BrandingService())->faviconFile();
        } catch (\Throwable) {
            $favicon = [
                "path" => dirname(__DIR__, 2) . "/public/favicon.svg",
                "mime" => "image/svg+xml",
            ];
        }

        $content = is_file($favicon["path"]) ? @file_get_contents($favicon["path"]) : false;
        if ($content === false) {
            View::renderError(404);
            return;
        }

        header("Content-Type: " . $favicon["mime"]);
        header("Content-Length: " . strlen($content));
        header("Cache-Control: public, max-age=300");
        header("X-Content-Type-Options: nosniff");

        echo $content;
        if (getenv("mode") !== "test") {
            exit();
        }
    }
}
