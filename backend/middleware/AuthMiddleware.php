<?php

require_once __DIR__ . '/../services/AuthService.php';

class AuthMiddleware
{
    public function before(array $params): void
    {
        $header = Flight::request()->getHeader('Authorization');
        if (!preg_match('/^Bearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/iD', $header, $matches)) {
            throw new ServiceException('A valid Bearer token is required. Please log in.', 401);
        }
        Flight::set('user', (new AuthService())->authenticate($matches[1]));
    }
}
