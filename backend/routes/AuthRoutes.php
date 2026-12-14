<?php

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../middleware/Logger.php';

class AuthRoutes
{
    public static function publicRoutes(): void
    {
        Flight::route('POST /api/auth/register', fn() => Api::run(function () {
            $user = (new AuthService())->register(Api::body());
            Flight::set('user', $user);
            Logger::info('registration user=' . $user['id'] . ' role=' . $user['role']);
            return $user;
        }, 201));

        Flight::route('POST /api/auth/login', fn() => Api::run(function () {
            $session = (new AuthService())->login(Api::body());
            $user = $session['user'];
            Flight::set('user', $user);
            Logger::info('login user=' . $user['id'] . ' role=' . $user['role']);
            return $session;
        }));
    }

    public static function protectedRoutes(): void
    {
        Flight::route('GET /api/auth/me', fn() => Api::run(fn() => Flight::get('user')));
    }
}
