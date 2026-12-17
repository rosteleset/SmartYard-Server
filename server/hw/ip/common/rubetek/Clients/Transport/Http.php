<?php

namespace hw\ip\common\rubetek\Clients\Transport;

use RuntimeException;

/**
 * HTTP transport with Digest authentication.
 */
final class Http
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $login,
        private readonly string $password,
        private readonly int    $timeout = 5,
    )
    {
    }

    public function get(string $path, ?int $timeout = null): string
    {
        return $this->request($path, timeout: $timeout);
    }

    /**
     * @param string[] $headers
     */
    public function post(string $path, string $body, array $headers = [], ?int $timeout = null): string
    {
        return $this->request($path, $body, $headers, $timeout);
    }

    /**
     * @param string[] $headers
     * @throws RuntimeException If the request fails or returns a non-2xx status.
     */
    private function request(string $path, ?string $body = null, array $headers = [], ?int $timeout = null): string
    {
        $options = [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
            CURLOPT_USERPWD => "$this->login:$this->password",
            CURLOPT_TIMEOUT => $timeout ?? $this->timeout,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        $ch = curl_init(rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/'));
        if ($ch === false || !curl_setopt_array($ch, $options)) {
            throw new RuntimeException('Failed to initialize HTTP request');
        }

        $response = curl_exec($ch);
        if ($response === false) {
            throw new RuntimeException('HTTP request failed: ' . curl_error($ch), curl_errno($ch));
        }

        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("HTTP request failed with status $status", $status);
        }

        return $response;
    }
}
