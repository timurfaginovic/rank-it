<?php

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = str_contains($path, "\0") ? false : realpath(__DIR__ . $path);
$docs = __DIR__ . '/docs';
if ($file !== false && ($file === $docs || str_starts_with($file, $docs . DIRECTORY_SEPARATOR)) && (is_file($file) || is_dir($file))) {
    return false;
}

$frontend = realpath(__DIR__ . '/../../frontend');
$path = $path === '/' ? '/index.html' : $path;
$isFrontend = $path === '/index.html' || preg_match('~^/(assets|css|js|views)/~', $path);
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) && $isFrontend && $frontend !== false) {
    $file = str_contains($path, "\0") ? false : realpath($frontend . $path);
    $types = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'ttf' => 'font/ttf',
        'txt' => 'text/plain; charset=utf-8',
    ];
    $type = $types[pathinfo($path, PATHINFO_EXTENSION)] ?? null;
    if ($type && $file !== false && str_starts_with($file, $frontend . DIRECTORY_SEPARATOR) && is_file($file)) {
        header("Content-Type: $type");
        header('X-Content-Type-Options: nosniff');
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            readfile($file);
        }
        return true;
    }
}

require __DIR__ . '/index.php';
