<?php

class AppConfig
{
    public static function get(): array
    {
        static $config;
        if ($config === null) {
            if (getenv('RANK_IT_DB_HOST') !== false) {
                $config = self::fromEnvironment();
            } else {
                $path = __DIR__ . '/config.php';
                if (!is_file($path)) {
                    throw new RuntimeException('Copy config.example.php to config.php and complete the local settings.');
                }
                $config = require $path;
            }
        }
        return $config;
    }

    private static function fromEnvironment(): array
    {
        $variables = [
            'host' => 'RANK_IT_DB_HOST',
            'port' => 'RANK_IT_DB_PORT',
            'database' => 'RANK_IT_DB_NAME',
            'username' => 'RANK_IT_DB_USER',
            'password' => 'RANK_IT_DB_PASSWORD',
            'jwt_secret' => 'RANK_IT_JWT_SECRET',
        ];
        $config = [];
        foreach ($variables as $key => $name) {
            $value = getenv($name);
            if ($value === false || $value === '') {
                throw new RuntimeException("Set the $name environment variable.");
            }
            $config[$key] = $value;
        }
        if (strlen($config['jwt_secret']) < 32) {
            throw new RuntimeException('Configure a JWT secret of at least 32 bytes.');
        }
        return $config;
    }
}
