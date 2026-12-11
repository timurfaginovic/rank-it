<?php

class AppConfig
{
    public static function get(): array
    {
        static $config;
        if ($config === null) {
            $path = __DIR__ . '/config.php';
            if (!is_file($path)) {
                throw new RuntimeException('Copy config.example.php to config.php and complete the local settings.');
            }
            $config = require $path;
        }
        return $config;
    }
}
