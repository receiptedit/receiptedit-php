# ReceiptEdit PHP client

Official PHP client for the free [ReceiptEdit API](https://receiptedit.com/developers).

- Make invoices, quotes, estimates, proforma invoices, credit notes, purchase orders, packing slips and receipts as PDF or PNG, in 11 languages.
- Work out document totals (no key needed).
- Make EU e-invoices: Factur-X, ZUGFeRD, XRechnung (UBL or CII) and Peppol BIS Billing 3.0, checked against the official rules.
- Check any e-invoice file against the official rules (no key needed).
- Look up 2026 US sales tax rates by state or by ZIP code (no key needed).

PHP 8.1 or newer with `ext-curl` and `ext-json`. No other dependencies.

Prefer a form to code? Use the free [receipt maker](https://receiptedit.com/receipt-maker) or [invoice generator](https://receiptedit.com/invoice-generator) in your browser.

## Install

```sh
composer require receiptedit/receiptedit
```

## Get a key

Making documents needs a free key from https://receiptedit.com/account/developer (300 documents a month, 10 a minute). Totals, layouts, sales tax and e-invoice checks need no key and do not count.

## Make an invoice PDF

```php
<?php
require 'vendor/autoload.php';

use ReceiptEdit\ReceiptEdit;

$client = new ReceiptEdit(apiKey: getenv('RECEIPTEDIT_API_KEY'));

$invoice = $client->invoices->create([
    'number' => 'INV-1001',
    'date' => '2026-12-23',
    'due_date' => '2027-01-22',
    'seller' => ['name' => 'Northwind Studio', 'address' => "12 Market Street\nPortland, OR 97205", 'email' => 'billing@northwind.example'],
    'buyer' => ['name' => 'Contoso Ltd', 'address' => "400 Pine Avenue\nSeattle, WA 98101"],
    'items' => [
        ['description' => 'Website design', 'quantity' => 1, 'unit_price' => 1200],
        ['description' => 'Hosting (12 months)', 'quantity' => 12, 'unit_price' => 15],
    ],
    'tax_rate' => 8.25,
    'tax_label' => 'Sales tax',
    'notes' => 'Thank you for your business.',
]);

$invoice->save('invoice.pdf');
echo $invoice->documentId, ' ', $invoice->total, ' ', $invoice->remainingMonth, PHP_EOL;
```

When `apiKey` is left out, the client reads `RECEIPTEDIT_API_KEY` from the environment.

`create()` returns a `ReceiptEdit\Document`:

| Property | Meaning |
| --- | --- |
| `data` | The file as a binary string |
| `contentType` | `application/pdf`, `image/png` or `application/xml` |
| `fileName` | Suggested file name |
| `documentId` | ID stamped into the file |
| `total` | Document total and currency, for example `"1493.85 USD"` |
| `remainingMonth` | Documents left this month |
| `replayed` | `true` when the answer is a stored copy for a repeated Idempotency-Key |
| `idempotencyKey` | The key that was sent |

`save($path)` writes the file. To send it to a browser:

```php
header('Content-Type: ' . $invoice->contentType);
header('Content-Disposition: attachment; filename="' . $invoice->fileName . '"');
echo $invoice->data;
```

## Get a download link instead of the file

```php
$link = $client->receipts->createLink([
    'seller' => ['name' => 'Elm Street Bakehouse', 'address' => "5 Elm Street\nAustin, TX 78701"],
    'items' => [
        ['description' => 'Sourdough loaf', 'quantity' => 2, 'unit_price' => 6.5],
        ['description' => 'Latte', 'unit_price' => 4.75],
    ],
    'tax_rate' => 8.25,
    'payment_method' => 'Card',
]);
echo $link->downloadUrl; // works for 24 hours
```

`createLink()` returns a `ReceiptEdit\DocumentLink` with `documentId`, `downloadUrl`, `expiresAt`, `fileName`, `format`, `totals`, `remaining`, `pdfDownloadUrl` and `einvoice` (for XML e-invoices), `total`, `replayed`, `idempotencyKey`, and the full JSON answer in `raw`.

## Totals without a file (no key)

```php
$client = new ReceiptEdit();
$totals = $client->invoices->totals([
    'seller' => ['name' => 'Northwind Studio'],
    'items' => [['description' => 'Consulting', 'quantity' => 3, 'unit_price' => 85]],
    'tax_rate' => 8.25,
])['totals'];
echo $totals['subtotal'], ' ', $totals['tax'], ' ', $totals['total'], PHP_EOL;
```

`$client->receipts->totals()` works the same way for receipts.

## Sales tax (no key)

```php
$all = $client->salesTax->list();        // all 50 states
$ny = $client->salesTax->get('New York'); // slug, name or two-letter code
echo $ny['state_sales_tax_pct'], ' ', $ny['avg_combined_sales_tax_pct'], PHP_EOL;
```

### By ZIP code (no key)

```php
$zip = $client->salesTax->zip('98101'); // or '98101-2034'
echo $zip['rate_pct'], ' ', $zip['accuracy'], PHP_EOL;
foreach ($zip['rates'] as $rate) {
    echo $rate['jurisdiction'], ' ', $rate['combined_rate_pct'], ' ', $rate['share'], PHP_EOL;
}
```

`rate_pct` is the rate for most of the ZIP. When parts of a ZIP have different rates, `mixed` is `true` and `rates` lists each one with its `share`. `accuracy` says how exact the answer is (`address`, `zip_plus_4`, `zip`, `estimate`, `statewide` or `state_only`). A badly formed ZIP throws `INVALID_INPUT` before any request is sent, and an unknown ZIP throws `ZIP_NOT_FOUND`. An unknown state throws `STATE_NOT_FOUND`.

Sales tax data is free for any use with a visible link to ReceiptEdit (https://receiptedit.com).

## Layouts, document types and languages (no key)

```php
$layouts = $client->layouts();
// $layouts['invoice'], $layouts['receipt'], $layouts['document_types'], $layouts['languages']
```

## More document options

Every field from the [OpenAPI file](https://receiptedit.com/api/v1/openapi.json) works. A few examples:

```php
// GST invoice with CGST and SGST, prices include tax, in Hindi labels
$client->invoices->create([
    'language' => 'hi', 'currency' => 'INR', 'locale' => 'en-IN',
    'seller' => ['name' => 'Northwind Studio', 'tax_id' => '27ABCDE1234F1Z5'],
    'items' => [['description' => 'Design work', 'quantity' => 1, 'unit_price' => 11800]],
    'taxes' => [['label' => 'CGST', 'rate' => 9], ['label' => 'SGST', 'rate' => 9]],
    'prices_include_tax' => true,
    'qr_code' => ['data' => 'upi://pay?pa=northwind@bank&am=11800', 'label' => 'Pay by UPI'],
]);

// A quote in the modern layout as PNG
$client->invoices->create([
    'document_type' => 'quote', 'layout' => 'modern', 'format' => 'png', 'valid_until' => '2027-01-31',
    'seller' => ['name' => 'Northwind Studio'],
    'items' => [['description' => 'Logo design', 'unit_price' => 450]],
]);
```

## EU e-invoices

Add an `einvoice` array to an invoice. `facturx` and `zugferd` return a Factur-X / ZUGFeRD PDF with the XML inside. `xrechnung`, `xrechnung_cii` and `peppol` return XML (`contentType` is `application/xml`). E-invoices need net prices, one VAT rate per line, a number, a date, and the seller and buyer country; parties can use `street`, `postal_code`, `city`, `country`, `contact_name`, `company_id` and `electronic_address`.

```php
$xml = $client->invoices->create([
    'language' => 'de', 'currency' => 'EUR', 'number' => 'RE-2026-0042', 'date' => '2026-12-23',
    'tax_rate' => 19, 'tax_label' => 'USt.',
    'seller' => [
        'name' => 'Lindenhof Druckerei GmbH', 'street' => 'Lindenstrasse 4', 'postal_code' => '10969', 'city' => 'Berlin', 'country' => 'DE',
        'tax_id' => 'DE123456789', 'contact_name' => 'Rechnungsstelle', 'phone' => '+49 30 1234567', 'email' => 'rechnung@lindenhof.example',
    ],
    'buyer' => ['name' => 'Stadtwerke Musterstadt', 'street' => 'Am Markt 1', 'postal_code' => '12345', 'city' => 'Musterstadt', 'country' => 'DE'],
    'items' => [['description' => 'Broschueren A5, 500 Stueck', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 420]],
    'einvoice' => ['format' => 'xrechnung', 'buyer_reference' => '991-01234-56', 'payment' => ['iban' => 'DE02 1203 0000 0000 2020 51']],
]);
$xml->save('RE-2026-0042.xml');
```

With `createLink()` the answer also has `pdfDownloadUrl` (a readable PDF copy of an XML e-invoice) and `einvoice` (`format`, `standard`, `valid`).

Every file is checked before it is returned. Missing input throws `EINVOICE_INPUT` (with `field`); a failed official rule throws `EINVOICE_RULES_FAILED` with the rules in `details`:

```php
use ReceiptEdit\ReceiptEditException;

try {
    $client->invoices->create($body);
} catch (ReceiptEditException $error) {
    if ($error->errorCode === 'EINVOICE_RULES_FAILED') {
        foreach ($error->details as $issue) {
            echo $issue['rule'], ': ', $issue['message'], PHP_EOL;
        }
    }
}
```

Tip: `$client->invoices->totals()` runs the same input checks for free, so you can test an e-invoice body without using your monthly allowance.

### Check an e-invoice file (no key)

```php
$report = $client->einvoices->validateFile('invoice.xml'); // XML or PDF file
// or: $client->einvoices->validate($xmlText);
var_dump($report['valid']);
echo $report['format'], PHP_EOL;
foreach ($report['errors'] as $issue) {
    echo $issue['rule'], ': ', $issue['message'], PHP_EOL;
}
```

The content type is guessed (PDF when the bytes start with `%PDF`, XML otherwise); pass it as the second argument to set it yourself. Up to 10 MB, 20 checks a minute. Nothing is stored.

## Retries and safe repeats

The client retries up to 2 times when the API answers `503 BUSY`, `429 RATE_LIMITED` (the per-minute limit) or `409 IDEMPOTENCY_IN_PROGRESS`, waiting the number of seconds in `Retry-After`. It also retries network errors (after 1 and 2 seconds). It does not retry the monthly limit or input errors.

Every `create()` and `createLink()` call sends an `Idempotency-Key`. If you do not pass one, the client makes a random UUID and uses it for every attempt of that call, so a retry never makes a second document. Pass your own key (for example your order number) to make repeats safe across processes:

```php
$client->invoices->create($body, idempotencyKey: 'order-' . $order->id);
```

The same key with the same body returns the same document for 24 hours and does not count again. The same key with a different body is refused with `IDEMPOTENCY_KEY_REUSED`.

## Errors

Failed calls throw `ReceiptEdit\ReceiptEditException`:

```php
use ReceiptEdit\ReceiptEditException;

try {
    $client->invoices->create($body);
} catch (ReceiptEditException $error) {
    echo $error->status, ' ', $error->errorCode, ' ', $error->field, ' ', $error->getMessage(), PHP_EOL;
    // also: $error->retryAfter, $error->details, $error->body
}
```

| Property | Meaning |
| --- | --- |
| `status` | HTTP status, or 0 for network errors and timeouts (also `getCode()`) |
| `errorCode` | API error code (also `getErrorCode()`) |
| `field` | The input field at fault, for example `items[0].unit_price` |
| `details` | For `EINVOICE_RULES_FAILED`: each official rule that failed |
| `retryAfter` | Seconds from the `Retry-After` header |
| `body` | The decoded error body |

Common codes: `INVALID_INPUT` (400, `field` names the field), `EINVOICE_INPUT` and `EINVOICE_RULES_FAILED` (422, the second with `details`), `KEY_REQUIRED` and `INVALID_KEY` (401), `KEY_BLOCKED` (403), `BRAND_NOT_ALLOWED` (422, the API makes documents for your own business only), `IDEMPOTENCY_KEY_REUSED` (422), `RATE_LIMITED` and `MONTHLY_LIMIT` (429), `BUSY` (503), `STATE_NOT_FOUND` and `ZIP_NOT_FOUND` (404), and `NETWORK_ERROR` or `TIMEOUT` (status 0).

## Options

```php
$client = new ReceiptEdit(
    apiKey: 're_live_...',        // RECEIPTEDIT_API_KEY is used when this is null
    baseUrl: 'https://receiptedit.com',
    maxRetries: 2,
    maxRetryDelay: 60,            // seconds; a longer Retry-After is not waited for
    timeout: 60,                  // seconds per attempt
    transport: null,              // your own ReceiptEdit\Http\TransportInterface, cURL by default
);
```

## Development

```sh
composer install
composer test                     # mock server tests, no network
RECEIPTEDIT_LIVE=1 composer test-live  # 8 calls to the free no-key endpoints on receiptedit.com
```

## Links

- Docs: https://receiptedit.com/developers
- OpenAPI: https://receiptedit.com/api/v1/openapi.json
- Free receipt maker: https://receiptedit.com/receipt-maker
- Free invoice generator: https://receiptedit.com/invoice-generator
- Support: hello@receiptedit.com

## License

MIT
