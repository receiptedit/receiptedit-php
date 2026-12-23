<?php

declare(strict_types=1);

namespace ReceiptEdit\Http;

/**
 * Default transport, built on ext-curl.
 */
final class CurlTransport implements TransportInterface
{
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new TransportException('Could not start a cURL request.');
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        // cURL adds "Expect: 100-continue" to larger bodies, which only adds a round trip.
        $lines[] = 'Expect:';

        $received = [];
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => $timeout > 0 ? (int) min(30000, $timeout * 1000) : 30000,
            CURLOPT_TIMEOUT_MS => $timeout > 0 ? (int) ($timeout * 1000) : 0,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$received): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $received[strtolower(trim($parts[0]))] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    // A new status line (for example after 100 Continue) starts a fresh header block.
                    $received = [];
                }
                return strlen($line);
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $content = curl_exec($handle);
        if ($content === false || !is_string($content)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            unset($handle);
            throw new TransportException($error !== '' ? $error : 'cURL error ' . $errno, $errno === CURLE_OPERATION_TIMEDOUT);
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);

        return new Response($status, $received, $content);
    }
}
