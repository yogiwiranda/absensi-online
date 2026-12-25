<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Middleware\MustNotLogin;

class Router
{
    private static array $routes = [];

    public static function add(string $method, string $path, string|array $handler, array $middlewares = []): void
    {
        $compiled = "#^" . $path . "$#";
        self::$routes[] = [
            "method" => $method,
            "path" => $compiled,
            "handler" => $handler,
            "middlewares" => $middlewares,
        ];
    }

    public static function get(string $path, string|array $handler, array $middlewares = []): void
    {
        self::add("GET", $path, $handler, $middlewares);
    }

    public static function post(string $path, string|array $handler, array $middlewares = []): void
    {
        self::add("POST", $path, $handler, $middlewares);
    }

    public static function run(): void
    {
        $requestUri = $_SERVER["REQUEST_URI"] ?? "/";
        $path = $_SERVER["PATH_INFO"] ?? parse_url($requestUri, PHP_URL_PATH) ?? "/";
        $method = strtoupper($_SERVER["REQUEST_METHOD"] ?? "GET");

        self::dispatch($path, $method);
    }

    public static function dispatch(string $path, string $method): void
    {
        $path = rtrim($path, "/") ?: "/";
        $isApi = str_starts_with($path, "/api/");

        $route = self::match($path, $method);

        if ($route === null) {
            if ($isApi) {
                View::json(["success" => false, "message" => "Endpoint tidak ditemukan"], 404);
                return;
            }
            View::renderError(404);
            return;
        }

        try {
            foreach ($route["middlewares"] as $middleware) {
                $instance = is_array($middleware)
                    ? new $middleware[0](...array_slice($middleware, 1))
                    : new $middleware();
                $instance->before();
            }

            if ($isApi && ApiAuth::denied()) {
                return;
            }

            if (!$isApi && self::isCsrfProtected($route)) {
                $submitted = $_POST["_csrf"] ?? "";
                if (!Csrf::validate($submitted)) {
                    View::renderError(419, "CSRF token tidak valid. Muat ulang halaman lalu coba lagi.");
                    return;
                }
            }

            $handler = $route["handler"];
            if (is_array($handler)) {
                [$class, $action] = $handler;
                (new $class())->{$action}(...$route["params"]);
            } elseif (is_callable($handler)) {
                $handler(...$route["params"]);
            }
        } catch (\Throwable $exception) {
            Logging::get("app")->error("Unhandled exception", [
                "message" => $exception->getMessage(),
                "file" => $exception->getFile(),
                "line" => $exception->getLine(),
            ]);

            if (getenv("mode") === "test") {
                throw $exception;
            }

            if ($isApi) {
                View::json(["success" => false, "message" => "Internal server error"], 500);
                return;
            }

            View::renderError(500);
        }
    }

    private static function match(string $path, string $method): ?array
    {
        foreach (self::$routes as $route) {
            if ($route["method"] !== $method) {
                continue;
            }
            if (preg_match($route["path"], $path, $matches)) {
                array_shift($matches);
                $route["params"] = $matches;
                return $route;
            }
        }

        return null;
    }

    private static function isCsrfProtected(array $route): bool
    {
        if ($route["method"] !== "POST") {
            return false;
        }

        foreach ($route["middlewares"] as $middleware) {
            $class = is_array($middleware) ? $middleware[0] : $middleware;
            if (is_a($class, MustNotLogin::class, true)) {
                return false;
            }
        }

        return true;
    }
}
