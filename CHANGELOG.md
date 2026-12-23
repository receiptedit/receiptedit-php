# Changelog

## 1.0.0 - 2026-12-23

First release.

- Invoices and receipts as PDF, PNG or XML e-invoice bytes (`create()`) or as a 24 hour download link (`createLink()`).
- Document totals without a key (`totals()`), including the e-invoice input checks.
- EU e-invoices: Factur-X, ZUGFeRD, XRechnung (UBL and CII) and Peppol, with failed rules in `details`.
- E-invoice file checks (`einvoices->validate()` and `validateFile()`).
- US sales tax by state (slug, name or code) and by ZIP code.
- Invoice and receipt layouts, document types and languages.
- Retries on `BUSY`, `RATE_LIMITED` and `IDEMPOTENCY_IN_PROGRESS` with `Retry-After`, and on network errors; one Idempotency-Key per document call, reused on every retry.
