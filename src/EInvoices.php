<?php

declare(strict_types=1);

namespace ReceiptEdit;

/**
 * Checks EU e-invoice files against the official rules. No key needed.
 */
final class EInvoices
{
    /** @internal */
    public function __construct(private readonly ReceiptEdit $client)
    {
    }

    /**
     * Checks an XRechnung, Peppol, UBL, CII, Factur-X or ZUGFeRD file against the official rules.
     *
     * @param string $file XML text, or the bytes of an XML or PDF file. Max 10 MB, 20 checks a minute. Nothing is stored.
     * @param string|null $contentType application/xml or application/pdf. Guessed from the content when left out.
     * @return array<string, mixed> The report: valid, format, syntax, checks, errors, warnings and more.
     */
    public function validate(string $file, ?string $contentType = null): array
    {
        $contentType ??= str_starts_with($file, '%PDF') ? 'application/pdf' : 'application/xml';
        $response = $this->client->send('POST', '/api/v1/einvoices/validate', rawBody: $file, contentType: $contentType);
        $report = ReceiptEdit::decode($response);
        return is_array($report) ? $report : [];
    }

    /**
     * Reads a file from disk and checks it. See validate().
     *
     * @return array<string, mixed>
     */
    public function validateFile(string $path, ?string $contentType = null): array
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new ReceiptEditException('Could not read ' . $path, 'INVALID_INPUT', field: 'file');
        }
        return $this->validate($data, $contentType);
    }
}
