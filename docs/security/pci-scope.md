# PCI DSS scope statement — Phase 15

## Scope

SkyGo **never touches cardholder data**. The payment architecture is:

- `PaymentController` initiates a payment via the provider abstraction
  (`App\Domain\Payments\Providers\*`) → response is a **hosted-redirect URL**
  (`return_url` back to `/pay/…` on the web app).
- The card PAN/CVV is entered **on the provider's hosted page** — it never
  traverses SkyGo's servers, DOM, or logs.
- Settlement is confirmed by **signed webhooks** (`WebhookController`,
  `signature_ok` verified per provider) → `ProcessPaymentEvent` job →
  ledger entries + documents.
- The dev "fake rail" (`payments/{ref}/simulate`) is a test double behind
  the same contract — it is excluded from production via `PAYMENTS_ENABLED`
  (`fake` is a dev-only provider key).

## SAQ type

**SAQ A** — e-commerce merchant fully outsourcing cardholder-data
functions to PCI-compliant third parties (hosted fields / redirect).
SkyGo's systems "do not store, process, or transmit cardholder data" in
the SAQ-A sense: no PAN storage columns exist in the schema (verified —
no `card*`/`pan`/`cvv` columns on any table), no card-element JS is
served, and webhooks carry only references + amounts + status.

## Residual responsibilities under SAQ A

- TLS everywhere in production (HSTS asserted by `SecurityHeaders`).
- The admin/web origins are CORS allow-listed; credentials are not used.
- Provider credentials live in `settings`/env — never logged, never in
  audit output (`AuditWriter::REDACTED` covers token/password/2FA fields).
- Webhook signature verification is mandatory (`signature_ok=false`
  events are recorded but rejected for processing).
- Incident-response + vendor-management duties remain (runbook:
  `docs/runbooks/payments.md`).

## PII (non-PCI) note

Travel-document numbers are PII, not CHD, but encrypted at rest
(`encrypted` cast on `document_no`) — see `docs/security/owasp-review.md` #6.
