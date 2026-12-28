<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

class View
{
    public static mixed $lastJson = null;
    public static int $lastStatus = 200;
    public static ?string $lastRedirect = null;

    public static function render(string $view, array $model = []): void
    {
        extract($model, EXTR_SKIP);

        ob_start();
        require __DIR__ . "/../View/header.php";
        require __DIR__ . "/../View/" . $view . ".php";
        require __DIR__ . "/../View/footer.php";
        $html = ob_get_clean();

        echo Csrf::injectForms($html, Csrf::token());
    }

    public static function renderAuth(string $view, array $model = []): void
    {
        extract($model, EXTR_SKIP);

        ob_start();
        require __DIR__ . "/../View/auth_header.php";
        require __DIR__ . "/../View/" . $view . ".php";
        require __DIR__ . "/../View/auth_footer.php";
        $html = ob_get_clean();

        echo Csrf::injectForms($html, Csrf::token());
    }

    public static function renderError(int $code, ?string $message = null): void
    {
        http_response_code($code);
        $errorCode = $code;
        $errorMessage = $message;
        ob_start();
        require __DIR__ . "/../View/error.php";
        echo ob_get_clean();

        if (getenv("mode") !== "test") {
            exit();
        }
    }

    public static function json(mixed $data, int $status = 200): void
    {
        self::$lastJson = $data;
        self::$lastStatus = $status;

        http_response_code($status);
        header("Content-Type: application/json; charset=utf-8");

        if (getenv("mode") !== "test") {
            echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit();
        }
    }

    public static function resetJson(): void
    {
        self::$lastJson = null;
        self::$lastStatus = 200;
        self::$lastRedirect = null;
    }

    public static function redirect(string $url): void
    {
        self::$lastRedirect = $url;

        if (getenv("mode") === "test") {
            return;
        }

        header("Location: " . $url);
        exit();
    }

    public static function download(string $filename, string $content, string $mime = "application/octet-stream"): void
    {
        header("Content-Type: " . $mime);
        header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
        header("Content-Length: " . strlen($content));

        if (getenv("mode") !== "test") {
            echo $content;
            exit();
        }
    }
}
