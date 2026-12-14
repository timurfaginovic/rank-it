<?php

ini_set('display_errors', '0');
date_default_timezone_set('UTC');

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../routes/Api.php';
require_once __DIR__ . '/../routes/AuthRoutes.php';
require_once __DIR__ . '/../routes/PlayerRoutes.php';
require_once __DIR__ . '/../middleware/AuthMiddleware.php';
require_once __DIR__ . '/../middleware/RoleMiddleware.php';

Flight::set('flight.allow_method_override', false);
RequestLoggingMiddleware::register();

Flight::map('error', function (Throwable $error) {
    Api::error($error);
    // A thrown middleware exception does not reach Flight's normal stop filter.
    Flight::response()->send();
});
Flight::map('notFound', fn() => Flight::json(['error' => 'Endpoint not found.'], 404));
Flight::map('methodNotFound', function ($route) {
    Flight::response()->header('Allow', implode(', ', $route->methods));
    Flight::json(['error' => 'Method not allowed.'], 405);
});

AuthRoutes::publicRoutes();
PlayerRoutes::publicRoutes();

Flight::group('', function () {
    AuthRoutes::protectedRoutes();
    PlayerRoutes::protectedRoutes();

    Flight::group('', function () {
        foreach (['users', 'challenges', 'challenge-items', 'attempts', 'attempt-items', 'external'] as $resource) {
            require __DIR__ . '/../routes/' . $resource . '.php';
        }
    }, [new RoleMiddleware([Roles::ADMIN])]);
}, [new AuthMiddleware()]);

try {
    Flight::start();
} catch (Throwable $error) {
    Flight::error($error);
}
