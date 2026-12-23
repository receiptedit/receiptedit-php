<?php

declare(strict_types=1);

namespace ReceiptEdit;

use ReceiptEdit\Http\Response;

/**
 * Invoices ($client->invoices) or receipts ($client->receipts).
 *
 * Request bodies are arrays with the fields from https://receiptedit.com/api/v1/openapi.json.
 */
final class Documents
{
    /** @internal */
    public function __construct(private readonly ReceiptEdit $client, private readonly string $path)
    {
    }

    /**
     * Makes the document and returns the file bytes: PDF or PNG, or XML for the xrechnung,
     * xrechnung_cii and peppol e-invoice formats (check contentType). Needs an API key.
     *
     * @param array<string, mixed> $body
     * @param string|null $idempotencyKey Any unique value up to 100 characters. A UUID is made when left out.
     */
    public function create(array $body, ?string $idempotencyKey = null): Document
    {
        $body['output'] = 'file';
        [$response, $key] = $this->client->sendDocument($this->path, $body, $idempotencyKey);
        $fileName = null;
        if (preg_match('/filename="([^"]+)"/', $response->header('content-disposition') ?? '', $match) === 1) {
            $fileName = $match[1];
        }
        $meta = self::meta($response);
        return new Document(
            data: $response->body,
            contentType: $response->header('content-type') ?? 'application/octet-stream',
            fileName: $fileName,
            documentId: $meta['documentId'],
            total: $meta['total'],
            remainingMonth: $meta['remainingMonth'],
            replayed: $meta['replayed'],
            idempotencyKey: $key,
        );
    }

    /**
     * Makes the document and returns a download link that works for 24 hours. Needs an API key.
     *
     * @param array<string, mixed> $body
     */
    public function createLink(array $body, ?string $idempotencyKey = null): DocumentLink
    {
        $body['output'] = 'link';
        [$response, $key] = $this->client->sendDocument($this->path, $body, $idempotencyKey);
        $raw = ReceiptEdit::decode($response);
        if (!is_array($raw)) {
            $raw = [];
        }
        $meta = self::meta($response);
        return new DocumentLink(
            documentId: (string) ($raw['document_id'] ?? $meta['documentId'] ?? ''),
            downloadUrl: (string) ($raw['download_url'] ?? ''),
            expiresAt: (string) ($raw['expires_at'] ?? ''),
            fileName: (string) ($raw['file_name'] ?? ''),
            format: (string) ($raw['format'] ?? ''),
            totals: is_array($raw['totals'] ?? null) ? $raw['totals'] : [],
            remaining: isset($raw['remaining']) ? (int) $raw['remaining'] : $meta['remainingMonth'],
            total: $meta['total'],
            remainingMonth: $meta['remainingMonth'],
            replayed: $meta['replayed'],
            idempotencyKey: $key,
            raw: $raw,
            pdfDownloadUrl: isset($raw['pdf_download_url']) ? (string) $raw['pdf_download_url'] : null,
            einvoice: is_array($raw['einvoice'] ?? null) ? $raw['einvoice'] : null,
        );
    }

    /**
     * Works out the totals without making a file. No key needed and not counted.
     * E-invoice bodies get the same input checks as create().
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function totals(array $body): array
    {
        return $this->client->json('POST', $this->path . '/totals', $body);
    }

    /**
     * @return array{documentId: ?string, total: ?string, remainingMonth: ?int, replayed: bool}
     */
    private static function meta(Response $response): array
    {
        $remaining = $response->header('x-ratelimit-remaining-month');
        $documentId = $response->header('x-receiptedit-document-id');
        $total = $response->header('x-receiptedit-total');
        return [
            'documentId' => $documentId === '' ? null : $documentId,
            'total' => $total === '' ? null : $total,
            'remainingMonth' => $remaining === null || $remaining === '' ? null : (int) $remaining,
            'replayed' => $response->header('idempotent-replayed') === 'true',
        ];
    }
}
