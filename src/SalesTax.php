<?php

declare(strict_types=1);

namespace ReceiptEdit;

/**
 * 2026 US sales tax rates by state and by ZIP code. No key needed.
 *
 * Sales tax data is free for any use with a visible link to ReceiptEdit (https://receiptedit.com).
 */
final class SalesTax
{
    /** @internal */
    public function __construct(private readonly ReceiptEdit $client)
    {
    }

    /**
     * All 50 states with base and average combined rates.
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->json('GET', '/api/v1/sales-tax');
    }

    /**
     * One state by slug ("new-york"), name ("New York") or code ("NY").
     * An unknown state throws STATE_NOT_FOUND (404).
     *
     * @return array<string, mixed>
     */
    public function get(string $state): array
    {
        $value = strtolower(trim($state));
        if ($value === '') {
            throw new ReceiptEditException(
                'state must be a state name, slug or two-letter code, for example "california", "New York" or "TX".',
                'INVALID_INPUT',
                field: 'state',
            );
        }
        $slug = (string) preg_replace('/[\s_]+/', '-', $value);
        return $this->client->json('GET', '/api/v1/sales-tax/' . rawurlencode($slug));
    }

    /**
     * Combined state and local rate for a US ZIP code ("98101" or "98101-2034").
     * An unknown ZIP throws ZIP_NOT_FOUND (404).
     *
     * @return array<string, mixed>
     */
    public function zip(string $zip): array
    {
        $value = trim($zip);
        if (preg_match('/^\d{5}(-?\d{4})?\z/', $value) !== 1) {
            throw new ReceiptEditException(
                'zip must be a 5-digit US ZIP code, for example "98101" or "98101-2034".',
                'INVALID_INPUT',
                field: 'zip',
            );
        }
        return $this->client->json('GET', '/api/v1/sales-tax/zip/' . rawurlencode($value));
    }
}
