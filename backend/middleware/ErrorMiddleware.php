<?php

require_once __DIR__ . '/RequestLoggingMiddleware.php';
require_once __DIR__ . '/../services/ServiceException.php';

class ErrorMiddleware
{
    public static function respond(Throwable $error): void
    {
        $status = 500;
        $message = 'The server could not complete this request.';

        if ($error instanceof ServiceException) {
            $status = $error->status;
            $message = $error->getMessage();
        } elseif ($error instanceof InvalidArgumentException) {
            $status = 400;
            $message = $error->getMessage();
        } elseif ($error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1048, 1062, 1265, 1364, 1366, 1406, 1451, 1452, 3819], true)) {
            $status = 400;
            $message = 'The record violates a data constraint or is referenced by another record.';
        }

        $context = RequestLoggingMiddleware::context();
        $databaseError = $error instanceof PDOException ? $error : $error->getPrevious();
        if ($databaseError instanceof PDOException) {
            // Driver messages can contain private values and SQL. Record the codes and location.
            Logger::error("$context status=$status database_error SQLSTATE=" . $databaseError->getCode()
                . ' driver=' . ($databaseError->errorInfo[1] ?? '-') . self::location($databaseError));
        } elseif ($status >= 400 && $status < 500 && Flight::get('logRoute') === '/api/auth/login') {
            Logger::error("$context status=$status failed_login");
        } elseif ($status === 401 || $status === 403) {
            Logger::error("$context status=$status request_rejected");
        } elseif ($status === 500 && !($error instanceof ServiceException)) {
            Logger::error("$context status=$status exception=" . $error::class . self::location($error));
        }

        $response = Flight::response();
        $response->clearBody();
        if ($status === 401) {
            $response->header('WWW-Authenticate', 'Bearer');
        }
        Flight::json(['error' => $message], $status);
    }

    private static function location(Throwable $error): string
    {
        return ' at=' . basename($error->getFile()) . ':' . $error->getLine();
    }
}
