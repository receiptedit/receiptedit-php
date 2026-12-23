<?php

declare(strict_types=1);

namespace ReceiptEdit;

/**
 * A made document as bytes, with the API's response headers.
 */
final class Document
{
    /**
     * @param string $data The file: PDF, PNG, or XML for the xrechnung, xrechnung_cii and peppol e-invoice formats.
     * @param string $contentType application/pdf, image/png or application/xml.
     * @param string|null $fileName Suggested file name.
     * @param string|null $documentId ID stamped into the file (X-ReceiptEdit-Document-Id).
     * @param string|null $total Document total and currency, for example "1493.85 USD".
     * @param int|null $remainingMonth Documents left this month.
     * @param bool $replayed True when the answer is a stored copy for a repeated Idempotency-Key.
     * @param string $idempotencyKey The key that was sent (yours, or one made by the client).
     */
    public function __construct(
        public readonly string $data,
        public readonly string $contentType,
        public readonly ?string $fileName,
        public readonly ?string $documentId,
        public readonly ?string $total,
        public readonly ?int $remainingMonth,
        public readonly bool $replayed,
        public readonly string $idempotencyKey,
    ) {
    }

    /** Writes the file to $path and returns the path. */
    public function save(string $path): string
    {
        if (file_put_contents($path, $this->data) === false) {
            throw new ReceiptEditException('Could not write ' . $path, 'WRITE_FAILED');
        }
        return $path;
    }
}
