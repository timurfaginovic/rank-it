<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// A separate PHP process gives each simulated request fresh Flight middleware and state.
if (($argv[1] ?? null) === '--request') {
    $_SERVER['REQUEST_METHOD'] = $argv[2];
    $_SERVER['REQUEST_URI'] = $argv[3];
    if (isset($argv[4])) {
        $_SERVER['HTTP_AUTHORIZATION'] = $argv[4];
    }

    ob_start();
    require __DIR__ . '/../public/index.php';
    $body = ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'body' => json_decode($body, true)], JSON_THROW_ON_ERROR);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/PlayerService.php';
require_once __DIR__ . '/../services/WorldBankService.php';
require_once __DIR__ . '/../middleware/RoleMiddleware.php';
require_once __DIR__ . '/../middleware/ErrorMiddleware.php';

function assertLocal(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

function assertRejected(callable $action, int $status): void
{
    try {
        $action();
    } catch (ServiceException $error) {
        assertLocal($error->status === $status, "Expected status $status, got {$error->status}.");
        return;
    }
    throw new RuntimeException("Expected rejection with HTTP $status.");
}

function localRequest(string $method, string $path, int $status, ?string $header = null): void
{
    $command = [PHP_BINARY, __FILE__, '--request', $method, $path];
    if ($header !== null) {
        $command[] = $header;
    }
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    assertLocal(is_resource($process), 'Could not start the request process.');
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    assertLocal(proc_close($process) === 0 && $errors === '', "The request process failed for $method $path.");
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    assertLocal($result['status'] === $status && is_string($result['body']['error'] ?? null), "$method $path did not return HTTP $status JSON.");
}

try {
    $info = __DIR__ . '/../logs/info.log';
    $errorLog = __DIR__ . '/../logs/error.log';
    $infoStart = is_file($info) ? filesize($info) : 0;
    $errorStart = is_file($errorLog) ? filesize($errorLog) : 0;

    localRequest('GET', '/api/auth/me', 401);
    localRequest('GET', '/api/users', 401, 'Bearer not-a-jwt');
    localRequest('GET', '/api/challenge-items/1', 401);
    localRequest('GET', '/api/attempt-items/1', 401);
    localRequest('POST', '/api/external/population-draft', 401);
    localRequest('GET', '/api/does-not-exist', 404);
    localRequest('POST', '/api/auth/login', 400);
    echo "PASS: Flight dispatch, guarded routes, malformed header, unknown route and JSON errors in CLI.\n";

    $middleware = new RoleMiddleware([Roles::ADMIN]);
    assertRejected(fn() => $middleware->before([]), 401);
    Flight::set('user', ['id' => 10, 'role' => Roles::USER]);
    assertRejected(fn() => $middleware->before([]), 403);
    Flight::set('user', ['id' => 11, 'role' => Roles::ADMIN]);
    $middleware->before([]);
    echo "PASS: Role middleware with explicit guests, users and admins.\n";

    $items = array_map(fn($id) => ['id' => $id, 'correct_position' => $id], range(1, 5));
    assertLocal(AttemptService::calculateScore($items, [1, 2, 3, 4, 5]) === 100, 'Perfect attempt did not score 100.');
    assertLocal(AttemptService::calculateScore($items, [1, 2, 4, 3, 5]) === 60, 'Three positions did not score 60.');
    assertLocal(AttemptService::calculateScore($items, [5, 1, 2, 3, 4]) === 0, 'A fully shifted attempt did not score zero.');
    assertRejected(fn() => AttemptService::calculateScore($items, [1, 1, 3, 4, 5]), 400);

    $validator = new class extends BaseService {
        public static function verifyPosition(mixed $value): int
        {
            return self::position($value, 'selected_position');
        }
    };
    foreach ([1, 5] as $value) {
        assertLocal($validator::verifyPosition($value) === $value, 'A position boundary was rejected.');
    }
    foreach ([0, 6, '3', 2.5, null] as $value) {
        assertRejected(fn() => $validator::verifyPosition($value), 400);
    }
    echo "PASS: Existing scoring and strict position-validation regressions.\n";

    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT UNIQUE, password_hash TEXT, role TEXT)');
        $pdo->exec('CREATE TABLE challenges (id INTEGER PRIMARY KEY, title TEXT, description TEXT, challenge_date TEXT, status TEXT)');
        $pdo->exec('CREATE TABLE challenge_items (id INTEGER PRIMARY KEY, challenge_id INTEGER, item_text TEXT, correct_position INTEGER)');
        $pdo->exec('CREATE TABLE attempts (id INTEGER PRIMARY KEY, user_id INTEGER, challenge_id INTEGER, score INTEGER, completed_at TEXT)');
        $pdo->exec('CREATE TABLE attempt_items (id INTEGER PRIMARY KEY, attempt_id INTEGER, challenge_item_id INTEGER, selected_position INTEGER)');

        $accountService = new UserService($pdo);
        $auth = new AuthService($accountService);
        $password = bin2hex(random_bytes(16));
        $account = $auth->register(['name' => 'Player', 'email' => 'qa@example.test', 'password' => $password, 'role' => Roles::ADMIN]);
        $other = $auth->register(['name' => 'Other player', 'email' => 'other-qa@example.test', 'password' => $password]);
        assertLocal($account['role'] === Roles::USER && !isset($account['password_hash']), 'Registration accepted a role or exposed a hash.');
        $stored = (new UserDao($pdo))->getById((int) $account['id']);
        assertLocal(password_verify($password, $stored['password_hash']), 'Registration failed to hash the password.');
        assertRejected(fn() => $accountService->verifyCredentials($account['email'], 'wrong-password'), 401);
        assertLocal($accountService->verifyCredentials($account['email'], $password) === $account, 'Valid credentials did not return the safe account.');

        $challengeDao = new ChallengeDao($pdo);
        $attemptDao = new AttemptDao($pdo);
        $itemDao = new ChallengeItemDao($pdo);
        $answerDao = new AttemptItemDao($pdo);
        $today = gmdate('Y-m-d');
        $challengeId = $challengeDao->create(['title' => 'CLI fixture', 'description' => 'Rank these labels.', 'challenge_date' => $today, 'status' => 'Published']);
        $attemptId = $attemptDao->create(['user_id' => $account['id'], 'challenge_id' => $challengeId, 'score' => 100, 'completed_at' => $today . ' 00:00:00']);
        $otherAttemptId = $attemptDao->create(['user_id' => $other['id'], 'challenge_id' => $challengeId, 'score' => 0, 'completed_at' => $today . ' 00:00:00']);
        $labels = ['Oak', 'Elm', 'Cedar', 'Fir', 'Willow'];
        foreach ($labels as $index => $label) {
            $itemId = $itemDao->create(['challenge_id' => $challengeId, 'item_text' => $label, 'correct_position' => $index + 1]);
            $answerDao->create(['attempt_id' => $attemptId, 'challenge_item_id' => $itemId, 'selected_position' => $index + 1]);
            if ($index === 0) {
                $answerDao->create(['attempt_id' => $otherAttemptId, 'challenge_item_id' => $itemId, 'selected_position' => 1]);
            }
        }

        $player = new PlayerService($pdo);
        $play = $player->play((int) $other['id']);
        assertLocal($play['attempt_in_progress'] && $play['attempt_id'] === null && array_diff($labels, $play['items']) === [], 'Play exposed an incomplete result or returned invalid item labels.');
        assertRejected(fn() => $player->result((int) $other['id'], $attemptId), 403);
        assertRejected(fn() => $player->result((int) $other['id'], $otherAttemptId), 404);
        assertLocal($player->result((int) $account['id'], $attemptId)['correct_order'] === $labels, 'The completed result did not show the correct order.');
        $leaderboard = $player->leaderboard('today');
        assertLocal(count($leaderboard) === 1 && $leaderboard[0]['points'] === 100 && !isset($leaderboard[0]['email']), 'Leaderboard ignored completion or privacy rules.');
        assertLocal($player->profile($other)['challenges_completed'] === 0, 'An incomplete attempt appeared in profile history.');
        assertLocal($player->profile($account)['current_streak'] === 1, 'The completed attempt did not contribute to the current streak.');
        echo "PASS: In-memory SQLite checks for registration, password hashing, ownership, completion and public standings.\n";
    } else {
        echo "SKIP: In-memory checks require pdo_sqlite.\n";
    }


    $records = [];
    foreach (['BIH', 'HRV', 'SRB', 'MNE', 'SVN'] as $index => $code) {
        $records[] = ['countryiso3code' => $code, 'country' => ['value' => $code], 'date' => '2023', 'value' => ($index + 1) * 100];
    }
    $source = fn() => ['status' => 200, 'body' => json_encode([['pages' => 1], $records], JSON_THROW_ON_ERROR)];
    $draft = (new WorldBankService($source))->createDraft(['year' => 2023]);
    assertLocal(array_column($draft['items'], 'item_text') === ['SVN', 'MNE', 'SRB', 'HRV', 'BIH'], 'Wrong sort order for population draft.');
    assertRejected(fn() => (new WorldBankService(fn() => ['status' => 200, 'body' => '{bad']))->createDraft(['year' => 2023]), 502);
    $timeout = fn() => ['status' => 0, 'body' => false, 'curl_code' => 28];
    assertRejected(fn() => (new WorldBankService($timeout))->createDraft(['year' => 2023]), 503);
    echo "PASS: World Bank service with injected success, invalid JSON and timeout.\n";

    ErrorMiddleware::respond(new RuntimeException('private internal detail'));
    assertLocal(Flight::response()->status() === 500 && !str_contains(Flight::response()->getBody(), 'private internal detail'), 'Unexpected errors expose internals.');
    $databaseError = new PDOException('private SQL statement');
    $databaseError->errorInfo = ['23000', 1451];
    ErrorMiddleware::respond($databaseError);
    assertLocal(Flight::response()->status() === 400 && !str_contains(Flight::response()->getBody(), 'private SQL statement'), 'Database errors expose internals.');

    $requests = substr(file_get_contents($info), $infoStart);
    $errors = substr(file_get_contents($errorLog), $errorStart);
    assertLocal(str_contains($requests, 'GET /api/auth/me 401') && str_contains($requests, 'GET /api/(unmatched) 404'), 'Final request statuses are missing.');
    assertLocal(str_contains($requests, 'external_api World Bank year=2023 status=success'), 'The successful provider event is missing.');
    assertLocal(str_contains($errors, 'status=401 request_rejected') && str_contains($errors, 'status=400 failed_login'), 'Rejections are missing from the error log.');
    assertLocal(str_contains($errors, 'exception=RuntimeException') && str_contains($errors, 'database_error SQLSTATE='), 'Exception events are missing.');
    assertLocal(str_contains($errors, 'external_api World Bank year=2023 status=failure'), 'The failed provider event is missing.');
    assertLocal(str_contains($errors, 'upstream_http=0 curl_code=28'), 'The timeout diagnostic is missing.');
    assertLocal(!str_contains($errors, 'private internal detail') && !str_contains($errors, 'private SQL statement'), 'Private details are in the logs.');
    echo "PASS: Central status logging and safe error responses.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
