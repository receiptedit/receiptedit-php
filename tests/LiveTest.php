<?php

declare(strict_types=1);

namespace ReceiptEdit\Tests;

use PHPUnit\Framework\TestCase;
use ReceiptEdit\ReceiptEdit;
use ReceiptEdit\ReceiptEditException;

/**
 * Live tests of the free no-key endpoints. They run only with RECEIPTEDIT_LIVE=1.
 *
 * RECEIPTEDIT_BASE_URL defaults to https://receiptedit.com. No API key is used and no documents are made.
 * 8 requests in total, about 2 seconds apart, to stay well under the per-minute limit.
 */
final class LiveTest extends TestCase
{
    private const INVOICE = [
        'number' => 'INV-SDK-PHP-1',
        'date' => '2026-12-23',
        'seller' => ['name' => 'Northwind Studio', 'address' => "12 Market Street\nPortland, OR 97205"],
        'buyer' => ['name' => 'Contoso Ltd'],
        'items' => [
            ['description' => 'Website design', 'quantity' => 1, 'unit_price' => 1200],
            ['description' => 'Hosting (12 months)', 'quantity' => 12, 'unit_price' => 15],
        ],
        'tax_rate' => 8.25,
        'tax_label' => 'Sales tax',
    ];

    private const RECEIPT = [
        'number' => 'R-SDK-PHP-1',
        'date' => '2026-12-23',
        'time' => '14:05',
        'seller' => ['name' => 'Elm Street Bakehouse', 'address' => "5 Elm Street\nAustin, TX 78701"],
        'items' => [['description' => 'Sourdough loaf', 'quantity' => 2, 'unit_price' => 6.5], ['description' => 'Latte', 'unit_price' => 4.75]],
        'tax_rate' => 8.25,
        'payment_method' => 'Card',
    ];

    private const XRECHNUNG = [
        'language' => 'de', 'currency' => 'EUR', 'number' => 'RE-SDK-PHP-1', 'date' => '2026-12-23', 'tax_rate' => 19, 'tax_label' => 'USt.',
        'seller' => ['name' => 'Lindenhof Druckerei GmbH', 'street' => 'Lindenstrasse 4', 'postal_code' => '10969', 'city' => 'Berlin', 'country' => 'DE',
            'tax_id' => 'DE123456789', 'contact_name' => 'Rechnungsstelle', 'phone' => '+49 30 1234567', 'email' => 'rechnung@lindenhof.example'],
        'buyer' => ['name' => 'Stadtwerke Musterstadt', 'street' => 'Am Markt 1', 'postal_code' => '12345', 'city' => 'Musterstadt', 'country' => 'DE', 'email' => 'eingang@stadtwerke.example'],
        'items' => [
            ['description' => 'Broschueren A5, 500 Stueck', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 420],
            ['description' => 'Satz und Gestaltung', 'quantity' => 3, 'unit' => 'hour', 'unit_price' => 65],
        ],
        'einvoice' => ['format' => 'xrechnung', 'buyer_reference' => '991-01234-56', 'payment' => ['iban' => 'DE02 1203 0000 0000 2020 51']],
    ];

    private ReceiptEdit $client;

    protected function setUp(): void
    {
        if (getenv('RECEIPTEDIT_LIVE') !== '1') {
            self::markTestSkipped('Set RECEIPTEDIT_LIVE=1 to run the live tests.');
        }
        $base = getenv('RECEIPTEDIT_BASE_URL');
        $this->client = new ReceiptEdit(apiKey: '', maxRetries: 0, baseUrl: $base === false || $base === '' ? ReceiptEdit::DEFAULT_BASE_URL : $base);
        usleep(2000000);
    }

    private function catch(callable $call): ReceiptEditException
    {
        try {
            $call();
        } catch (ReceiptEditException $error) {
            return $error;
        }
        self::fail('Expected a ReceiptEditException');
    }

    public function testLayouts(): void
    {
        $layouts = $this->client->layouts();
        self::assertSame(['classic', 'modern'], array_column($layouts['invoice'], 'id'));
        self::assertContains('thermal', array_column($layouts['receipt'], 'id'));
    }

    public function testStateByName(): void
    {
        self::assertSame('new-york', $this->client->salesTax->get('New York')['slug']);
    }

    public function testStateByCode(): void
    {
        self::assertSame('Texas', $this->client->salesTax->get('TX')['state']);
    }

    public function testZip(): void
    {
        $seattle = $this->client->salesTax->zip('98101');
        self::assertSame('WA', $seattle['state_code']);
        self::assertIsNumeric($seattle['rate_pct']);
        self::assertContains($seattle['accuracy'], ['address', 'zip_plus_4', 'zip', 'estimate', 'statewide', 'state_only']);
        self::assertNotEmpty($seattle['rates']);
    }

    public function testZipNotFound(): void
    {
        $error = $this->catch(fn () => $this->client->salesTax->zip('00000'));
        self::assertSame([404, 'ZIP_NOT_FOUND'], [$error->status, $error->errorCode]);
    }

    public function testInvoiceTotals(): void
    {
        $totals = $this->client->invoices->totals(self::INVOICE)['totals'];
        self::assertEquals([1380, 113.85, 1493.85], [$totals['subtotal'], $totals['tax'], $totals['total']]);
    }

    public function testReceiptTotals(): void
    {
        self::assertEquals(19.21, $this->client->receipts->totals(self::RECEIPT)['totals']['total']);
    }

    public function testEinvoiceInputCheckedOnTotals(): void
    {
        $body = self::XRECHNUNG;
        unset($body['seller']['country']);
        $error = $this->catch(fn () => $this->client->invoices->totals($body));
        self::assertSame([422, 'EINVOICE_INPUT', 'seller.country'], [$error->status, $error->errorCode, $error->field]);
    }
}
