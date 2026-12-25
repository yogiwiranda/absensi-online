<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;

class Logging
{
    private static array $loggers = [];

    public static function get(string $name = "app"): Logger
    {
        if (!isset(self::$loggers[$name])) {
            $logger = new Logger(strtolower($name));
            $handler = new RotatingFileHandler(
                __DIR__ . "/../Logs/" . strtolower($name) . ".log",
                5,
                (getenv("APP_DEBUG")) ? Level::Debug : Level::Info
            );
            $handler->setFormatter(new LineFormatter(
                "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
                "Y-m-d H:i:s"
            ));
            $logger->pushHandler($handler);
            self::$loggers[$name] = $logger;
        }

        return self::$loggers[$name];
    }
}
