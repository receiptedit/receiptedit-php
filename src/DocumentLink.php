<?php

declare(strict_types=1);

namespace ReceiptEdit;

/**
 * Answer for createLink(). downloadUrl works for 24 hours.
 *
 * For XML e-invoices, pdfDownloadUrl is a readable PDF copy and einvoice is ['format', 'standard', 'valid'].
 */
final class DocumentLink
{
    /**
     * @param array<string, mixed> $totals
     * @param array<string, mixed>|null $einvoice
     * @param array<string, mixed> $raw The full JSON answer.
     */
    public function __construct(
        public readonly string $documentId,
        public readonly string $downloadUrl,
        public readonly string $expiresAt,
        public readonly string $fileName,
        public readonly string $format,
        public readonly array $totals,
        public readonly ?int $remaining,
        public readonly ?string $total,
        public readonly ?int $remainingMonth,
        public readonly bool $replayed,
        public readonly string $idempotencyKey,
        public readonly array $raw,
        public readonly ?string $pdfDownloadUrl = null,
        public readonly ?array $einvoice = null,
    ) {
    }
}
