# Webhooks in local staging

Run npm run staging and npm run stripe:listen from the project root in separate terminals. Install the official Stripe CLI on PATH or under private/stripe/stripe.exe. The listener reads the test key in .env.staging, sets an empty STRIPE_WEBHOOK_SECRET from the CLI, and stops on a secret mismatch. Keep this file private. The app must be running on 127.0.0.1 port 8190. No public tunnel is needed.

The CLI forwards invoice.paid to POST /api/stripe/webhook. Stripe test previews use fictional customers and generic descriptions. Marking a preview paid in Stripe test mode produces an inbox entry. A preview alone never creates a customer invoice. To exercise reconciliation, record the exact hosted test link against a fictional staging payment request before paying its full USD total. An already-paid invoice is skipped. The invoice path, currency, total, amount paid and zero remaining balance must agree. A paid event also covers out-of-band payments. It is not proof of a card transaction.

Open Settings > Webhook inbox to review verified events. The inbox holds encrypted request bodies and searchable metadata. Protect APP_KEY separately and retain previous keys for as long as encrypted data needs to be read. No raw payloads, request headers or credentials are shown. Fix unmatched invoices before using Retry. Reprocessing uses the saved verified body. An unexpected failure returns HTTP 503. Invalid signatures and live events are rejected before storage.

The local listener runs cleanup on startup and daily while open. Run node ops/staging.mjs --prune-webhooks to prune explicitly. WEBHOOK_RETENTION_DAYS defaults to 30 after processing. Review, received and failed rows remain until resolved. Backup retention is separate.

For another provider add a distinct POST route, provider-specific signature verifier, environment and signing secret. Verify before storing, use a provider and environment scoped event ID and register a handler in WebhookInbox. Never use credentials in URLs. For multiple accounts of one provider, add a non-secret account identifier to routing and deduplication before enabling them.

Production remains disabled. A future rollout requires a separate public HTTPS destination and signing secret, production-specific mode checks, a running Laravel scheduler, and provider invoice ID mapping for rotated hosted links.
