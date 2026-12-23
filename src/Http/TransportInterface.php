<?php

declare(strict_types=1);

namespace ReceiptEdit\Http;

/**
 * Sends one HTTP request. Implement this to use your own HTTP stack.
 */
interface TransportInterface
{
    /**
     * @param array<string, string> $headers
     * @param float $timeout Seconds for the whole request. 0 means no limit.
     *
     * @throws TransportException When no HTTP answer arrives (connection failure, timeout).
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
