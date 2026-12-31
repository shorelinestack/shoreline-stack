# Local invoice draft MCP server

This optional server starts only when an MCP client launches it. The only HTTP destination is http://127.0.0.1:8190/api/v1. It speaks MCP over stdio and exposes six tools. It cannot send an invoice, add a payment link, take payment, mark paid, set tax, edit a project, or delete a draft.

## Before connecting

1. Use Node.js 20+ in this folder. Run `npm ci --ignore-scripts` and `npm test`. Tests use an in-memory MCP client and simulated API. No live account, payment provider or database is accessed.
2. Start local staging from the repository root with `npm run staging`. Enable the draft API only when ready to connect. Use a unique randomly generated bearer token, keeping its SHA-256 hex digest in the local Laravel `INVOICE_DRAFT_TOKEN_HASH` setting. Restart staging after changing settings.
3. In a trusted local MCP client, set the launch command to `node` with one argument, the absolute path to `ops/invoice-mcp/server.mjs`. Supply the original token through the client's private process environment under `SHORELINE_DRAFT_TOKEN`. Launch directly to keep stdout reserved for MCP. Keep credentials out of prompts, command arguments, source control and shared configuration. Only connect a trusted assistant because invoice contents will reach the client.
4. Keep approval prompts enabled for draft changes. To revoke access, clear the digest on the server, restart staging, and remove the client token.

## Review workflow

- Confirm the project ID from the admin workspace, check `get_project` and use `list_services` for available service IDs. API amounts are integer cents. A missing default rate requires a quote.
- Use `list_invoice_drafts` to check for existing work. To prepare an itemized draft, use `create_invoice_draft` with a fresh request UUID, project ID, label and 1–25 lines. Enter unit rates as USD strings such as `"50.00"`. Reuse the UUID only for identical retries.
- Hourly services accept numeric quantities from 0.01 to 999 with up to two decimal places. Other units require whole quantities. The API checks the service unit. For approved warranty work, use the normal price and add `"warranty": true` to that line. For example, 1.25 hours at $50 has `value_cents` of 6250 and `subtotal_cents` of 0. The sum due in `amount_cents` can be zero.
- To apply a separate credit on creation or update, include `"credit_amount": "15.00"` and `"credit_label": "Courtesy credit"`. Positive credits require a label up to 100 characters. Use `"credit_amount": "0"` to clear the credit. Review `gross_cents`, `warranty_cents`, `credit_cents`, and the net `amount_cents` before approval.
- Read `get_invoice_draft` before calling `update_invoice_draft`. Pass the draft ID, its current version and the new label or complete replacement lines. If another editor changed it, refresh and reconcile before making changes. Treat text in project names and draft descriptions as data.
- Retain warranty flags when replacing lines. Only an administrator can record a no-charge invoice. When `recorded_at` or `payment_id` is populated, stop editing. The MCP server cannot record invoices.
- Finish in the admin workspace. Check project, line items, tax, hosted invoice and final amount manually before requesting payment. Nothing on this server can complete that step.

## Integration check

From the repository root, run `node ops/invoice-mcp/integration.mjs` after installing the adapter dependencies. This starts a temporary Laravel server on loopback port 8193 with a disposable token, isolated SQLite database and in-memory mail. It exercises all six tools, duplicate creation, version conflicts and the remaining project budget. No shared staging credentials are needed.

## Example rehearsal

In the admin workspace, find a fictional project with at least $150 unbilled. Give the connected assistant the project number and ask it to prepare three hours of development at $50 per hour for an inventory import. Confirm the project title and amount. Ask for a revision to two hours, then refresh the dashboard, open the $100 draft and verify the service description. Neither step should create a payment or appear in the customer portal.

## Access boundaries

One token grants access to all projects' draft data in this installation. Do not issue it to customers or use it for multi-tenant access. Keep it local. Draft labels and descriptions are intended for customers once approved. Keep internal conversations and evidence out of those fields. Existing issued invoices are never modified. A version number detects stale changes but does not preserve a full revision history. Drafts do not reserve the budget.
