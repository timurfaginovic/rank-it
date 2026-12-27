<?php

use Firebase\JWT\JWT;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

date_default_timezone_set('UTC');
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../services/UserService.php';
require_once __DIR__ . '/../config/AppConfig.php';
require_once __DIR__ . '/HttpChecks.php';

function expectM4(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$http = new HttpChecks($argv[1] ?? 'http://127.0.0.1:8000');
$ids = ['attempts' => [], 'challenges' => [], 'users' => []];
$admin = null;
$adminToken = null;
$exitCode = 0;

try {
    $users = new UserService();
    $password = bin2hex(random_bytes(16));
    $suffix = bin2hex(random_bytes(8));
    $infoPath = __DIR__ . '/../logs/info.log';
    $errorPath = __DIR__ . '/../logs/error.log';
    $infoStart = is_file($infoPath) ? filesize($infoPath) : 0;
    $errorStart = is_file($errorPath) ? filesize($errorPath) : 0;

    $admin = $users->create(['name' => 'Milestone 4 test admin', 'email' => "m4-admin-$suffix@example.test", 'password' => $password, 'role' => Roles::ADMIN]);
    $adminToken = $http->request('POST', '/api/auth/login', 200, ['email' => $admin['email'], 'password' => $password])['token'];

    foreach ([
        ['email' => 'not-an-email', 'password' => $password],
        ['email' => $admin['email']],
        ['email' => $admin['email'], 'password' => ''],
        ['email' => $admin['email'], 'password' => str_repeat('é', 37)],
        ['email' => $admin['email'], 'password' => "$password\0"],
        ['email' => $admin['email'], 'password' => $password, 'role' => Roles::ADMIN],
    ] as $invalidLogin) {
        $http->request('POST', '/api/auth/login', 400, $invalidLogin);
    }

    $newPlayer = ['name' => 'Test player', 'email' => "m4-player-$suffix@example.test", 'password' => $password];
    foreach ([
        ['name' => '   '], ['name' => str_repeat('A', 101)], ['email' => 'bad-email'], ['password' => 'short'],
    ] as $overrides) {
        $http->request('POST', '/api/auth/register', 400, array_replace($newPlayer, $overrides));
    }
    $account = $http->request('POST', '/api/auth/register', 201, [
        'name' => 'Milestone 4 test player',
        'email' => "m4-player-$suffix@example.test",
        'password' => $password,
        'role' => 'admin',
    ]);
    $ids['users'][] = $account['id'];
    $http->request('POST', '/api/auth/register', 400, [
        'name' => 'Duplicate registration',
        'email' => strtoupper($account['email']),
        'password' => $password,
    ]);
    expectM4($account['role'] === 'user' && !isset($account['password_hash']), 'Public registration changed the role or exposed a hash.');
    $http->request('POST', '/api/auth/login', 401, ['email' => $account['email'], 'password' => 'incorrect-password']);
    $session = $http->request('POST', '/api/auth/login', 200, ['email' => $account['email'], 'password' => $password]);
    $token = $session['token'];
    expectM4($http->request('GET', '/api/auth/me', 200, null, $token)['id'] === $account['id'], 'The token did not restore the expected account.');

    $http->request('GET', '/api/auth/me', 401);
    $http->request('GET', '/api/auth/me', 401, null, 'malformed-token');
    $expired = JWT::encode(['sub' => (int) $account['id'], 'iat' => time() - 600, 'exp' => time() - 5], AppConfig::get()['jwt_secret'], 'HS256');
    $http->request('GET', '/api/auth/me', 401, null, $expired);
    $wrongSignature = JWT::encode(['sub' => (int) $account['id'], 'exp' => time() + 60], bin2hex(random_bytes(32)), 'HS256');
    $http->request('GET', '/api/auth/me', 401, null, $wrongSignature);
    $withoutExpiration = JWT::encode(['sub' => (int) $account['id']], AppConfig::get()['jwt_secret'], 'HS256');
    $http->request('GET', '/api/auth/me', 401, null, $withoutExpiration);
    foreach (array_keys($ids + ['challenge-items' => [], 'attempt-items' => []]) as $resource) {
        $http->request('GET', '/api/' . $resource, 403, null, $token);
        $http->request('GET', '/api/' . $resource . '/1', 403, null, $token);
    }
    $http->request('POST', '/api/external/population-draft', 403, ['year' => 2023], $token);
    $http->request('GET', '/api/no-such-endpoint', 404);
    $http->request('PATCH', '/api/users/' . $account['id'], 200, ['role' => Roles::ADMIN], $adminToken);
    $http->request('GET', '/api/users', 200, null, $token);
    $http->request('PATCH', '/api/users/' . $account['id'], 200, ['role' => Roles::USER], $adminToken);
    $http->request('GET', '/api/users', 403, null, $token);

    expectM4($http->request('GET', '/api/player/today') === null, 'Use a test database without a challenge published today.');
    $order = ['Oak', 'Fir', 'Elm', 'Cedar', 'Willow'];
    $challenge = $http->request('POST', '/api/challenges', 201, [
        'title' => 'Milestone 4 test challenge', 'description' => 'Rank these test labels.',
        'challenge_date' => gmdate('Y-m-d'), 'status' => 'Published', 'items' => $order,
    ], $adminToken);
    $ids['challenges'][] = $challenge['id'];

    $summary = $http->request('GET', '/api/player/today');
    expectM4($summary['id'] === $challenge['id'] && !isset($summary['items']), 'The public summary leaked item data.');
    $play = $http->request('GET', '/api/player/play', 200, null, $token);
    expectM4($play['attempt_id'] === null && count($play['items']) === 5 && array_diff($order, $play['items']) === [], 'Play did not return the five item labels.');
    expectM4(count(array_filter($play['items'], 'is_string')) === 5, 'The Play endpoint exposed more than item labels.');

    $submission = ['challenge_id' => $challenge['id'], 'ranking' => $order];
    $http->request('POST', '/api/player/attempts', 400, $submission + ['user_id' => $admin['id']], $token);
    $http->request('POST', '/api/player/attempts', 400, ['challenge_id' => $challenge['id'], 'ranking' => array_fill(0, 5, $order[0])], $token);
    $http->request('POST', '/api/player/attempts', 400, ['challenge_id' => $challenge['id'], 'ranking' => array_slice($order, 0, 4)], $token);
    $result = $http->request('POST', '/api/player/attempts', 201, $submission, $token);
    $ids['attempts'][] = $result['id'];
    expectM4($result['score'] === 100 && $result['user_id'] === $account['id'] && $result['correct_order'] === $order, 'Server scoring or ownership is wrong.');
    $http->request('GET', '/api/player/attempts/' . $result['id'], 403, null, $adminToken);
    $saved = $http->request('GET', '/api/player/attempts/' . $result['id'], 200, null, $token);
    expectM4($saved === $result, 'The stored result differs from the submitted result.');
    $http->request('POST', '/api/player/attempts', 400, $submission, $token);
    $http->request('DELETE', '/api/users/' . $account['id'], 400, null, $adminToken);
    $profile = $http->request('GET', '/api/player/profile', 200, null, $token);
    expectM4($profile['total_points'] === 100 && $profile['challenges_completed'] === 1, 'The profile did not include the completed attempt.');
    foreach (['today', 'week', 'all'] as $period) {
        $leaderboard = $http->request('GET', '/api/player/leaderboard/' . $period);
        $entry = array_values(array_filter($leaderboard, fn($row) => $row['id'] === $account['id']))[0] ?? [];
        expectM4(($entry['points'] ?? 0) === 100 && !isset($entry['email']), "The $period leaderboard is incorrect.");
    }

    if (in_array('--world-bank', $argv, true)) {
        $draft = $http->request('POST', '/api/external/population-draft', 200, ['year' => 2023], $adminToken);
        $populations = array_column($draft['items'], 'population');
        $ordered = $populations;
        rsort($ordered, SORT_NUMERIC);
        expectM4($draft['status'] === 'Draft' && count($populations) === 5 && $populations === $ordered, 'World Bank data was not a usable sorted draft.');
        $record = $http->request('POST', '/api/challenges', 201, [
            'title' => $draft['title'], 'description' => $draft['description'],
            'challenge_date' => gmdate('Y-m-d'), 'status' => 'Draft',
            'items' => array_column($draft['items'], 'item_text'),
        ], $adminToken);
        $ids['challenges'][] = $record['id'];
    }

    $info = substr(file_get_contents($infoPath), $infoStart);
    $errors = substr(file_get_contents($errorPath), $errorStart);
    expectM4(str_contains($info, 'registration user=' . $account['id'] . ' role=user'), 'The successful registration event is missing.');
    expectM4(str_contains($info, 'login user=' . $account['id'] . ' role=user'), 'The successful login event is missing.');
    expectM4(str_contains($info, 'GET /api/auth/me 200 user=' . $account['id'] . ' role=user'), 'The authenticated request status is missing.');
    expectM4(str_contains($info, 'GET /api/(unmatched) 404'), 'The unmatched request status is missing.');
    expectM4(str_contains($errors, 'status=401 failed_login') && str_contains($errors, 'status=403 request_rejected'), 'The rejected requests are missing.');
    expectM4(str_contains($errors, 'database_error SQLSTATE='), 'The foreign-key error was not logged.');
    foreach ([$password, $token, $adminToken, $expired, $wrongSignature] as $secret) {
        expectM4(!str_contains($info, $secret) && !str_contains($errors, $secret), 'A sensitive value appeared in the logs.');
    }

    // Delete the attempt and then the test player to prove their old token loses access.
    $http->request('DELETE', '/api/attempts/' . $result['id'], 200, null, $adminToken);
    array_pop($ids['attempts']);
    $http->request('DELETE', '/api/users/' . $account['id'], 200, null, $adminToken);
    array_pop($ids['users']);
    $http->request('GET', '/api/auth/me', 401, null, $token);
    echo "PASS: Milestone 4 authentication, permissions, ownership, scoring, profile, leaderboards and logs.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    foreach ($ids as $resource => $records) {
        foreach ($records as $id) {
            try {
                $http->request('DELETE', "/api/$resource/$id", 200, null, $adminToken);
            } catch (Throwable $error) {
                fwrite(STDERR, "Fixture cleanup failed for $resource #$id.\n");
                $exitCode = 1;
            }
        }
    }
    if ($admin !== null) {
        $users->delete((int) $admin['id']);
    }
}

exit($exitCode);
