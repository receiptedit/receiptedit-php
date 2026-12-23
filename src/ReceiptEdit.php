<?php

declare(strict_types=1);

namespace ReceiptEdit;

use ReceiptEdit\Http\CurlTransport;
use ReceiptEdit\Http\Response;
use ReceiptEdit\Http\TransportException;
use ReceiptEdit\Http\TransportInterface;

/**
 * Client for the free ReceiptEdit API. Docs: https://receiptedit.com/developers
 *
 * ```php
 * $client = new ReceiptEdit\ReceiptEdit(apiKey: getenv('RECEIPTEDIT_API_KEY'));
 * $pdf = $client->invoices->create([...]);
 * ```
 */
final class ReceiptEdit
{
    public const VERSION = '1.0.0';
    public const DEFAULT_BASE_URL = 'https://receiptedit.com';

    /** status:code pairs that are safe to retry after waiting Retry-After seconds. */
    private const RETRYABLE = ['503:BUSY', '429:RATE_LIMITED', '409:IDEMPOTENCY_IN_PROGRESS'];

    public readonly ?string $apiKey;
    public readonly string $baseUrl;
    public readonly int $maxRetries;
    public readonly float $maxRetryDelay;
    public readonly float $timeout;

    /** Invoices, quotes, estimates, proforma invoices, credit notes, purchase orders and packing slips. */
    public readonly Documents $invoices;
    /** Receipts, donation receipts and rent receipts. */
    public readonly Documents $receipts;
    /** US sales tax by state and by ZIP code. No key needed. */
    public readonly SalesTax $salesTax;
    /** E-invoice checks. No key needed. */
    public readonly EInvoices $einvoices;

    private readonly TransportInterface $transport;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param string|null $apiKey Free key from https://receiptedit.com/account/developer.
     *     RECEIPTEDIT_API_KEY is used when this is null. Only needed to make documents.
     * @param string $baseUrl Defaults to https://receiptedit.com
     * @param int $maxRetries Retries on BUSY, per-minute limits and network errors. Default 2.
     * @param float $maxRetryDelay Longest wait in seconds before a retry. A longer Retry-After is not waited for. Default 60.
     * @param float $timeout Seconds per attempt. Default 60. 0 turns it off.
     * @param TransportInterface|null $transport Your own HTTP transport. Defaults to cURL.
     * @param callable(float): void|null $sleep Waits the given seconds. Defaults to usleep().
     */
    public function __construct(
        ?string $apiKey = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        int $maxRetries = 2,
        float $maxRetryDelay = 60,
        float $timeout = 60,
        ?TransportInterface $transport = null,
        ?callable $sleep = null,
    ) {
        if ($apiKey === null) {
            $env = getenv('RECEIPTEDIT_API_KEY');
            $apiKey = $env === false ? null : $env;
        }
        $this->apiKey = $apiKey;
        $base = rtrim($baseUrl, '/');
        $this->baseUrl = $base === '' ? self::DEFAULT_BASE_URL : $base;
        $this->maxRetries = max(0, $maxRetries);
        $this->maxRetryDelay = $maxRetryDelay;
        $this->timeout = $timeout;
        $this->transport = $transport ?? new CurlTransport();
        $this->sleep = $sleep ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1000000));
            }
        };
        $this->invoices = new Documents($this, '/api/v1/invoices');
        $this->receipts = new Documents($this, '/api/v1/receipts');
        $this->salesTax = new SalesTax($this);
        $this->einvoices = new EInvoices($this);
    }

    /**
     * Invoice and receipt layouts, document types and languages. No key needed.
     *
     * @return array<string, mixed>
     */
    public function layouts(): array
    {
        return $this->json('GET', '/api/v1/layouts');
    }

    /**
     * @internal
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    public function json(string $method, string $path, ?array $body = null): array
    {
        $result = self::decode($this->send($method, $path, $body));
        return is_array($result) ? $result : [];
    }

    /**
     * @internal
     * @param array<string, mixed> $body
     * @return array{0: Response, 1: string}
     */
    public function sendDocument(string $path, array $body, ?string $idempotencyKey): array
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw new ReceiptEditException(
                'An API key is needed to make documents. Get a free key at https://receiptedit.com/account/developer.',
                'KEY_REQUIRED',
                401,
            );
        }
        // One key for every attempt of this call, so a retry never makes a second document.
        $key = $idempotencyKey !== null && $idempotencyKey !== '' ? $idempotencyKey : self::uuid4();
        return [$this->send('POST', $path, $body, auth: true, idempotencyKey: $key), $key];
    }

    /**
     * Sends a request with retries. Throws ReceiptEditException for anything but a 2xx answer.
     *
     * @internal
     * @param array<string, mixed>|null $body
     */
    public function send(
        string $method,
        string $path,
        ?array $body = null,
        bool $auth = false,
        ?string $idempotencyKey = null,
        ?string $rawBody = null,
        ?string $contentType = null,
    ): Response {
        $headers = [
            'Accept' => 'application/json, application/pdf, image/png, application/xml',
            'User-Agent' => 'receiptedit-php/' . self::VERSION,
        ];
        $data = null;
        if ($rawBody !== null) {
            $headers['Content-Type'] = $contentType ?? 'application/octet-stream';
            $data = $rawBody;
        } elseif ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                $data = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            } catch (\JsonException $error) {
                throw new ReceiptEditException('The request body could not be turned into JSON: ' . $error->getMessage(), 'INVALID_INPUT', previous: $error);
            }
        }
        if ($auth) {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        $url = $this->baseUrl . $path;

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($method, $url, $headers, $data, $this->timeout);
            } catch (TransportException $failure) {
                if ($attempt < $this->maxRetries) {
                    ($this->sleep)((float) min(2 ** $attempt, $this->maxRetryDelay));
                    continue;
                }
                if ($failure->timedOut) {
                    throw new ReceiptEditException('No answer within ' . $this->timeout . ' seconds', 'TIMEOUT', previous: $failure);
                }
                throw new ReceiptEditException('Network error: ' . $failure->getMessage(), 'NETWORK_ERROR', previous: $failure);
            }
            if ($response->isSuccess()) {
                return $response;
            }
            $error = self::errorFromResponse($response);
            $wait = $error->retryAfter ?? 1.0;
            if ($attempt < $this->maxRetries
                && in_array($error->status . ':' . $error->errorCode, self::RETRYABLE, true)
                && $wait <= $this->maxRetryDelay
            ) {
                ($this->sleep)($wait);
                continue;
            }
            throw $error;
        }
    }

    /** @internal */
    public static function decode(Response $response): mixed
    {
        if ($response->body === '') {
            return null;
        }
        try {
            return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new ReceiptEditException('The API answer was not valid JSON.', 'INVALID_RESPONSE', $response->status, body: $response->body, previous: $error);
        }
    }

    private static function errorFromResponse(Response $response): ReceiptEditException
    {
        $retryAfter = self::parseRetryAfter($response->header('retry-after'));
        $body = null;
        if ($response->body !== '') {
            try {
                $body = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $body = $response->body;
            }
        }
        $code = 'HTTP_' . $response->status;
        $message = 'Request failed with HTTP ' . $response->status;
        $field = null;
        $details = null;
        if (is_array($body)) {
            $error = $body['error'] ?? null;
            if (is_array($error)) {
                $code = is_string($error['code'] ?? null) && $error['code'] !== '' ? $error['code'] : $code;
                $message = is_string($error['message'] ?? null) && $error['message'] !== '' ? $error['message'] : $message;
                $field = is_string($error['field'] ?? null) ? $error['field'] : null;
                $details = is_array($error['details'] ?? null) && array_is_list($error['details']) ? $error['details'] : null;
            } elseif (is_string($error) && $error !== '') {
                // Sales tax 404s: {"error": "state_not_found" or "zip_not_found", "message": ...}
                $code = strtoupper($error);
                $message = is_string($body['message'] ?? null) && $body['message'] !== '' ? $body['message'] : $message;
            }
        }
        return new ReceiptEditException($message, $code, $response->status, $field, $details, $retryAfter, $body);
    }

    private static function parseRetryAfter(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }
        $time = strtotime($value);
        return $time === false ? null : max(0.0, (float) ($time - time()));
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
