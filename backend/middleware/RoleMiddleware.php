<?php

require_once __DIR__ . '/../services/Roles.php';
require_once __DIR__ . '/../services/ServiceException.php';

class RoleMiddleware
{
    public function __construct(private array $allowedRoles)
    {
    }

    public function before(array $params): void
    {
        $user = Flight::get('user');
        if ($user === null) {
            throw new ServiceException('Please log in.', 401);
        }
        if (!in_array($user['role'], $this->allowedRoles, true)) {
            throw new ServiceException('You do not have permission to perform this action.', 403);
        }
    }
}
