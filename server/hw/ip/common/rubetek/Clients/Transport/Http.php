<?php

namespace hw\ip\common\rubetek\Clients\Transport;

use RuntimeException;

/**
 * HTTP transport with Digest authentication.
 */
final class Http
{
    public function __construct(
        private readonly string $url,
        private readonly string $login,
        private readonly string $password,
        private readonly int    $timeout = 5,
    )
    {
    }

    /**
     * @param string[] $headers
     * @throws RuntimeException If the request fails or returns a non-2xx status.
     */
    public function post(string $body, array $headers = []): string
    {
        $ch = curl_init($this->url);
        if ($ch === false || !curl_setopt_array($ch, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
                CURLOPT_USERPWD => "$this->login:$this->password",
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
            ])) {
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
