<?php

require_once __DIR__ . '/../services/PlayerService.php';

class PlayerRoutes
{
    public static function publicRoutes(): void
    {
        Flight::route('GET /api/player/today', fn() => Api::run(fn() => (new PlayerService())->today()));
        Flight::route('GET /api/player/leaderboard/@period', fn($period) => Api::run(fn() => (new PlayerService())->leaderboard($period)));
    }

    public static function protectedRoutes(): void
    {
        Flight::route('GET /api/player/play', fn() => Api::run(fn() => (new PlayerService())->play((int) Flight::get('user')['id'])));
        Flight::route('POST /api/player/attempts', fn() => Api::run(fn() => (new PlayerService())->submit((int) Flight::get('user')['id'], Api::body()), 201));
        Flight::route('GET /api/player/attempts/@id', fn($id) => Api::run(fn() => (new PlayerService())->result((int) Flight::get('user')['id'], Api::id($id))));
        Flight::route('GET /api/player/profile', fn() => Api::run(fn() => (new PlayerService())->profile(Flight::get('user'))));
    }
}
