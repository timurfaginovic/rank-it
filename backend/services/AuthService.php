<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

require_once __DIR__ . '/UserService.php';
require_once __DIR__ . '/Roles.php';
require_once __DIR__ . '/../config/AppConfig.php';

class AuthService
{
    public function __construct(private ?UserService $users = null)
    {
    }

    public function register(array $data): array
    {
        $data['role'] = Roles::USER;
        return $this->users()->create($data);
    }

    public function login(array $data): array
    {
        if (array_diff(array_keys($data), ['email', 'password'])) {
            throw new ServiceException('Provide only email and password.');
        }
        if (!is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)) {
            throw new ServiceException('Enter your email and password.');
        }
        $email = UserService::validateEmail($data['email']);
        $password = $data['password'];
        if ($password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new ServiceException('Enter a password up to 72 bytes without null characters.');
        }

        $account = $this->users()->verifyCredentials($email, $password);
        $now = time();
        $token = JWT::encode(['sub' => (int) $account['id'], 'iat' => $now, 'exp' => $now + 3600], $this->secret(), 'HS256');
        return ['user' => $account, 'token' => $token];
    }

    public function authenticate(string $token): array
    {
        $key = new Key($this->secret(), 'HS256');
        try {
            $claims = JWT::decode($token, $key);
        } catch (UnexpectedValueException | DomainException $error) {
            throw new ServiceException('Your session is invalid or expired. Please log in.', 401);
        }

        if (!is_int($claims->exp ?? null) || !is_int($claims->sub ?? null) || $claims->sub < 1 || $claims->sub > 4294967295) {
            throw new ServiceException('Your session is invalid. Please log in.', 401);
        }

        return $this->users()->getAuthenticatedAccount($claims->sub);
    }

    private function users(): UserService
    {
        return $this->users ??= new UserService();
    }

    private function secret(): string
    {
        $secret = AppConfig::get()['jwt_secret'] ?? '';
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('Configure a JWT secret of at least 32 bytes.');
        }
        return $secret;
    }
}
