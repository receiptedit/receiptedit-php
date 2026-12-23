<?php

declare(strict_types=1);

namespace ReceiptEdit\Tests;

use PHPUnit\Framework\TestCase;
use ReceiptEdit\ReceiptEdit;
use ReceiptEdit\ReceiptEditException;

/**
 * Retry, idempotency and error tests with a local mock server. Makes no real documents.
 */
final class MockTest extends TestCase
{
    private const BODY = ['seller' => ['name' => 'Northwind Studio'], 'items' => [['description' => 'Design', 'quantity' => 1, 'unit_price' => 20]]];
    private const BUSY = ['status' => 503, 'json' => ['error' => ['code' => 'BUSY', 'message' => 'busy']], 'headers' => ['Retry-After' => '0']];
    private const PER_MINUTE = ['status' => 429, 'json' => ['error' => ['code' => 'RATE_LIMITED', 'message' => 'slow']], 'headers' => ['Retry-After' => '0']];

    private static MockServer $server;
    /** @var list<float> */
    private array $waits = [];

    public static function setUpBeforeClass(): void
    {
        self::$server = new MockServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /** @return array<string, mixed> */
    private static function pdf(): array
    {
        return ['status' => 200, 'raw' => "%PDF-1.7 fake\x00\xff", 'headers' => [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-INV-1.pdf"',
            'X-ReceiptEdit-Document-Id' => '11111111-2222-4333-8444-555555555555',
            'X-ReceiptEdit-Total' => '22 USD',
            'X-RateLimit-Remaining-Month' => '299',
        ]];
    }

    private function client(?string $apiKey = 're_live_test', float $maxRetryDelay = 60, ?string $baseUrl = null): ReceiptEdit
    {
        $this->waits = [];
        return new ReceiptEdit(
            apiKey: $apiKey,
            baseUrl: $baseUrl ?? self::$server->url . '/',
            maxRetryDelay: $maxRetryDelay,
            timeout: 5,
            sleep: function (float $seconds): void {
                $this->waits[] = $seconds;
            },
        );
    }

    /** @return array<string, mixed> */
    private static function sentJson(int $index = 0): array
    {
        return json_decode(self::$server->seen()[$index]['body'], true, 512, JSON_THROW_ON_ERROR);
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

    public function testDefaults(): void
    {
        self::assertSame('https://receiptedit.com', ReceiptEdit::DEFAULT_BASE_URL);
        $client = new ReceiptEdit(apiKey: 'x');
        self::assertSame('https://receiptedit.com', $client->baseUrl);
        self::assertSame(2, $client->maxRetries);
        self::assertSame(60.0, $client->maxRetryDelay);
        self::assertSame(60.0, $client->timeout);
        self::assertSame('1.0.0', ReceiptEdit::VERSION);
    }

    public function testRetriesBusyAndRateLimitWithSameIdempotencyKey(): void
    {
        self::$server->reset([self::BUSY, self::PER_MINUTE, self::pdf()]);
        $doc = $this->client()->invoices->create(self::BODY);
        $seen = self::$server->seen();
        self::assertCount(3, $seen);
        $keys = array_unique(array_map(static fn (array $r): string => $r['headers']['idempotency-key'], $seen));
        self::assertCount(1, $keys);
        self::assertSame($doc->idempotencyKey, $keys[0]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $doc->idempotencyKey);
        self::assertSame([0.0, 0.0], $this->waits);
        self::assertSame('Bearer re_live_test', $seen[0]['headers']['authorization']);
        self::assertSame('receiptedit-php/1.0.0', $seen[0]['headers']['user-agent']);
        self::assertSame('application/json', $seen[0]['headers']['content-type']);
        self::assertSame('/api/v1/invoices', $seen[0]['path']);
        self::assertSame('file', self::sentJson()['output']);
        self::assertSame("%PDF-1.7 fake\x00\xff", $doc->data);
        self::assertSame('application/pdf', $doc->contentType);
        self::assertSame('11111111-2222-4333-8444-555555555555', $doc->documentId);
        self::assertSame('22 USD', $doc->total);
        self::assertSame(299, $doc->remainingMonth);
        self::assertSame('invoice-INV-1.pdf', $doc->fileName);
        self::assertFalse($doc->replayed);
    }

    public function testMissingRetryAfterWaitsOneSecond(): void
    {
        self::$server->reset([['status' => 409, 'json' => ['error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS', 'message' => 'wait']]], self::pdf()]);
        $this->client()->receipts->create(self::BODY);
        self::assertSame([1.0], $this->waits);
        self::assertSame('/api/v1/receipts', self::$server->seen()[1]['path']);
    }

    public function testGivesUpAfterTwoRetries(): void
    {
        self::$server->reset([self::BUSY, self::BUSY, self::BUSY, self::pdf()]);
        $error = $this->catch(fn () => $this->client()->receipts->create(self::BODY));
        self::assertSame([503, 'BUSY'], [$error->status, $error->errorCode]);
        self::assertSame(503, $error->getCode());
        self::assertCount(3, self::$server->seen());
    }

    public function testOwnIdempotencyKey(): void
    {
        self::$server->reset([self::pdf()]);
        $doc = $this->client()->invoices->create(self::BODY, idempotencyKey: 'order-1001');
        self::assertSame('order-1001', self::$server->seen()[0]['headers']['idempotency-key']);
        self::assertSame('order-1001', $doc->idempotencyKey);
    }

    public function testMonthlyLimitNotRetried(): void
    {
        self::$server->reset([['status' => 429, 'json' => ['error' => ['code' => 'MONTHLY_LIMIT', 'message' => 'used']], 'headers' => ['Retry-After' => '0']]]);
        $error = $this->catch(fn () => $this->client()->invoices->create(self::BODY));
        self::assertSame('MONTHLY_LIMIT', $error->errorCode);
        self::assertSame(0.0, $error->retryAfter);
        self::assertCount(1, self::$server->seen());
        self::assertSame([], $this->waits);
    }

    public function testInputErrorNotRetried(): void
    {
        self::$server->reset([['status' => 400, 'json' => ['error' => ['code' => 'INVALID_INPUT', 'message' => 'bad', 'field' => 'items[0].unit_price']]]]);
        $error = $this->catch(fn () => $this->client()->invoices->totals(self::BODY));
        self::assertSame([400, 'INVALID_INPUT', 'items[0].unit_price', 'bad'], [$error->status, $error->errorCode, $error->field, $error->getMessage()]);
        self::assertCount(1, self::$server->seen());
        self::assertArrayNotHasKey('authorization', self::$server->seen()[0]['headers']);
        self::assertSame('/api/v1/invoices/totals', self::$server->seen()[0]['path']);
    }

    public function testLongRetryAfterIsNotWaitedFor(): void
    {
        self::$server->reset([['status' => 429, 'json' => ['error' => ['code' => 'RATE_LIMITED', 'message' => 'slow']], 'headers' => ['Retry-After' => '60']]]);
        $error = $this->catch(fn () => $this->client(maxRetryDelay: 5)->invoices->create(self::BODY));
        self::assertSame(['RATE_LIMITED', 60.0], [$error->errorCode, $error->retryAfter]);
        self::assertSame([], $this->waits);
        self::assertCount(1, self::$server->seen());
    }

    public function testCreateLink(): void
    {
        self::$server->reset([['status' => 200, 'json' => [
            'document_id' => 'abc', 'download_url' => 'https://example.com/f', 'expires_at' => '2026-12-24T00:00:00Z',
            'file_name' => 'r.pdf', 'format' => 'pdf', 'totals' => ['total' => 5], 'remaining' => 10,
        ], 'headers' => ['X-RateLimit-Remaining-Month' => '10', 'Idempotent-Replayed' => 'true', 'X-ReceiptEdit-Total' => '5 USD']]]);
        $link = $this->client()->receipts->createLink(self::BODY);
        self::assertSame('link', self::sentJson()['output']);
        self::assertSame('https://example.com/f', $link->downloadUrl);
        self::assertSame('abc', $link->documentId);
        self::assertSame(10, $link->remaining);
        self::assertSame(10, $link->remainingMonth);
        self::assertSame('5 USD', $link->total);
        self::assertSame(5, $link->totals['total']);
        self::assertTrue($link->replayed);
        self::assertNull($link->pdfDownloadUrl);
        self::assertSame($link->idempotencyKey, self::$server->seen()[0]['headers']['idempotency-key']);
    }

    public function testNoKey(): void
    {
        self::$server->reset([['status' => 200, 'json' => ['invoice' => [['id' => 'classic']], 'receipt' => []]]]);
        $client = $this->client(apiKey: '');
        $error = $this->catch(fn () => $client->invoices->create(self::BODY));
        self::assertSame([401, 'KEY_REQUIRED'], [$error->status, $error->errorCode]);
        self::assertSame('classic', $client->layouts()['invoice'][0]['id']);
        $seen = self::$server->seen();
        self::assertCount(1, $seen);
        self::assertSame('/api/v1/layouts', $seen[0]['path']);
        self::assertArrayNotHasKey('authorization', $seen[0]['headers']);
        self::assertArrayNotHasKey('idempotency-key', $seen[0]['headers']);
    }

    public function testStateNotFoundAndSlug(): void
    {
        self::$server->reset([['status' => 404, 'json' => ['error' => 'state_not_found', 'message' => 'Unknown state slug']]]);
        $error = $this->catch(fn () => $this->client()->salesTax->get(' New Hampshire '));
        self::assertSame([404, 'STATE_NOT_FOUND', 'Unknown state slug'], [$error->status, $error->errorCode, $error->getMessage()]);
        self::assertSame('/api/v1/sales-tax/new-hampshire', self::$server->seen()[0]['path']);
        self::assertSame('INVALID_INPUT', $this->catch(fn () => $this->client()->salesTax->get('  '))->errorCode);
    }

    public function testZipFormatCheckAndNotFound(): void
    {
        self::$server->reset([['status' => 404, 'json' => ['error' => 'zip_not_found', 'message' => 'Send a 5-digit US ZIP code']]]);
        $client = $this->client();
        foreach (['9810', '98101-20', 'abcde', "98101\nx"] as $bad) {
            $error = $this->catch(fn () => $client->salesTax->zip($bad));
            self::assertSame(['INVALID_INPUT', 'zip', 0], [$error->errorCode, $error->field, $error->status]);
        }
        self::assertSame([], self::$server->seen());
        $error = $this->catch(fn () => $client->salesTax->zip(' 00000 '));
        self::assertSame([404, 'ZIP_NOT_FOUND'], [$error->status, $error->errorCode]);
        self::assertSame('/api/v1/sales-tax/zip/00000', self::$server->seen()[0]['path']);
    }

    public function testZipPlusFour(): void
    {
        self::$server->reset([['status' => 200, 'json' => ['zip' => '98101', 'state_code' => 'WA', 'rate_pct' => 10.55]]]);
        $zip = $this->client()->salesTax->zip('98101-2034');
        self::assertSame('WA', $zip['state_code']);
        self::assertSame(10.55, $zip['rate_pct']);
        self::assertSame('/api/v1/sales-tax/zip/98101-2034', self::$server->seen()[0]['path']);
    }

    public function testValidateSendsRawFile(): void
    {
        $report = ['valid' => true, 'format' => 'XRechnung (UBL)', 'errors' => [], 'warnings' => []];
        self::$server->reset(array_fill(0, 3, ['status' => 200, 'json' => $report]));
        $client = $this->client(apiKey: '');
        self::assertTrue($client->einvoices->validate('<Invoice/>')['valid']);
        $client->einvoices->validate("%PDF-1.7 fake\x00");
        $client->einvoices->validate('<?xml version="1.0"?><x/>', 'text/xml');
        $seen = self::$server->seen();
        self::assertSame(['application/xml', 'application/pdf', 'text/xml'], array_map(static fn (array $r): string => $r['headers']['content-type'], $seen));
        self::assertSame('<Invoice/>', $seen[0]['body']);
        self::assertSame("%PDF-1.7 fake\x00", $seen[1]['body']);
        self::assertSame('/api/v1/einvoices/validate', $seen[0]['path']);
        self::assertArrayNotHasKey('authorization', $seen[0]['headers']);
    }

    public function testRuleFailuresKeepDetails(): void
    {
        $details = [['rule' => 'BR-DE-15', 'message' => 'Buyer reference is missing']];
        self::$server->reset([['status' => 422, 'json' => ['error' => ['code' => 'EINVOICE_RULES_FAILED', 'message' => 'rules failed', 'field' => 'einvoice', 'details' => $details]]]]);
        $error = $this->catch(fn () => $this->client()->invoices->create(self::BODY));
        self::assertSame('EINVOICE_RULES_FAILED', $error->errorCode);
        self::assertSame('einvoice', $error->field);
        self::assertSame('BR-DE-15', $error->details[0]['rule']);
        self::assertSame($details, $error->getDetails());
        self::assertCount(1, self::$server->seen());
    }

    public function testXmlEinvoiceBytes(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Invoice/>';
        self::$server->reset([['status' => 200, 'raw' => $xml, 'headers' => ['Content-Type' => 'application/xml', 'Content-Disposition' => 'attachment; filename="RE-1.xml"']]]);
        $doc = $this->client()->invoices->create(self::BODY + ['einvoice' => ['format' => 'xrechnung']]);
        self::assertSame('application/xml', $doc->contentType);
        self::assertSame('RE-1.xml', $doc->fileName);
        self::assertSame($xml, $doc->data);
        self::assertSame('xrechnung', self::sentJson()['einvoice']['format']);
        $path = sys_get_temp_dir() . '/receiptedit-php-test-' . bin2hex(random_bytes(4)) . '.xml';
        self::assertSame($path, $doc->save($path));
        self::assertSame($xml, file_get_contents($path));
        unlink($path);
    }

    public function testUnknownErrorBody(): void
    {
        self::$server->reset([['status' => 502, 'raw' => 'Bad gateway', 'headers' => ['Content-Type' => 'text/plain']]]);
        $error = $this->catch(fn () => $this->client()->layouts());
        self::assertSame([502, 'HTTP_502', 'Bad gateway'], [$error->status, $error->errorCode, $error->body]);
    }

    public function testNetworkErrorsRetriedThenThrown(): void
    {
        $client = $this->client(baseUrl: 'http://127.0.0.1:9');
        $error = $this->catch(fn () => $client->salesTax->list());
        self::assertContains($error->errorCode, ['NETWORK_ERROR', 'TIMEOUT']);
        self::assertSame(0, $error->status);
        self::assertSame([1.0, 2.0], $this->waits);
    }
}
