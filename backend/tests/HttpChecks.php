<?php

class HttpChecks
{
    public function __construct(private string $base)
    {
        if (!preg_match('~^http://127\.0\.0\.1:[0-9]+$~D', $base)) {
            throw new InvalidArgumentException('Use a localhost API URL.');
        }
    }

    public function request(string $method, string $path, int $expected = 200, mixed $data = null, ?string $token = null, bool $raw = false): mixed
    {
        $curl = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($data !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, $raw ? $data : json_encode($data, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($status !== $expected) {
            throw new RuntimeException("$method $path returned HTTP $status; expected $expected.");
        }
        $json = is_string($body) ? json_decode($body, true, 512, JSON_THROW_ON_ERROR) : null;
        $key = $expected >= 400 ? 'error' : 'data';
        if (!is_array($json) || !array_key_exists($key, $json)) {
            throw new RuntimeException("$method $path did not return the expected JSON envelope.");
        }
        return $json[$key];
    }
}
