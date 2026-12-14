<?php

class Logger
{
    public static function info(string $message): void
    {
        self::write('info', $message);
    }

    public static function error(string $message): void
    {
        self::write('error', $message);
    }

    private static function write(string $level, string $message): void
    {
        $directory = __DIR__ . '/../logs';
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            error_log('Rank It could not initialize its log directory.');
            return;
        }
        $message = str_replace(["\r", "\n"], ' ', $message);
        $line = '[' . gmdate('Y-m-d H:i:s') . '] ' . strtoupper($level) . ' ' . $message . PHP_EOL;
        if (@file_put_contents("$directory/$level.log", $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('Rank It could not write its application log.');
        }
    }
}
