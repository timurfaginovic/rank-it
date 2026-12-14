<?php

require_once __DIR__ . '/Logger.php';

class RequestLoggingMiddleware
{
    public static function register(): void
    {
        Flight::before('start', function () {
            Flight::set('user', null);
            Flight::set('logRoute', '(unmatched)');
            Flight::response()->header('Cache-Control', 'no-store');

            // Flight's after-start filter can be skipped when middleware throws.
            // PHP shutdown runs after Flight has sent either response.
            register_shutdown_function([self::class, 'finish']);
        });
        Flight::eventDispatcher()->on('flight.route.matched', function ($route) {
            Flight::set('logRoute', $route->pattern);
        });
    }

    public static function context(): string
    {
        $user = Flight::get('user') ?? [];
        $method = Flight::request()->method;
        $route = Flight::get('logRoute') ?? '(unmatched)';
        return "$method $route user=" . ($user['id'] ?? '-') . ' role=' . ($user['role'] ?? '-');
    }

    public static function finish(): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (!is_string($path) || !preg_match('~^/api(?:/|$)~i', $path)) {
            return;
        }
        $status = http_response_code() ?: Flight::response()->status();
        $method = Flight::request()->method;
        $route = Flight::get('logRoute');
        if ($route === '(unmatched)') {
            // Only known route patterns go in logs. Unknown paths may contain private input.
            $route = '/api/(unmatched)';
        }
        $user = Flight::get('user') ?? [];
        Logger::info("$method $route $status user=" . ($user['id'] ?? '-') . ' role=' . ($user['role'] ?? '-'));
    }
}
