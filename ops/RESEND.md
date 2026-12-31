# Shoreline Stack transactional email

Microsoft 365 receives replies at contact@shorelinestack.com. Leave the apex MX records alone. Laravel sends from notifications@mail.shorelinestack.com only when Resend is explicitly selected.

## Local delivery test

1. In https://resend.com/api-keys create Shoreline Local with Sending access restricted to mail.shorelinestack.com.
2. Put RESEND_API_KEY=re_... in private/resend.env on your workstation. Keep it out of Git and chat. Leave the normal staging mailer unchanged.
3. From the project directory run the offline check in Command Prompt.

    php artisan shoreline:resend-check --env=staging

4. To submit one real message, use your own recipient. This bypasses Mailpit for this message only.

    php artisan shoreline:resend-check --env=staging --send=contact@shorelinestack.com

5. Check Resend delivery status, the inbox and spam. Repeat with an external mailbox you control. Confirm replies address contact@shorelinestack.com. If a submission times out, inspect Resend before retrying.

## Production rollout

1. Review and release the code through the normal PR and approved release workflow with MAIL_MAILER=array. Verify the current release contains the Resend SDK.
2. Create a separate domain-restricted sending key for production. In Resend prepare an HTTPS endpoint at https://shorelinestack.com/api/resend/webhook for email.sent, email.delivered, email.failed, email.bounced, email.delivery_delayed, email.complained and email.suppressed. Keep the signing secret separate from the sending key.
3. Back up /srv/shoreline-portal/shared/.env privately. Set RESEND_API_KEY and RESEND_WEBHOOK_SECRET there. Keep the existing file owner and permissions. Never put credentials into the release or shell history.
4. Rebuild configuration with php artisan config:cache as shoreline in the current release and reload php8.4-fpm as root. Verify a signed test event in Settings > Webhook inbox. A missing secret returns 404. Invalid signatures return 400. The inbox records delivery events independently of business records. A processed bounce means the event was handled, not that the message arrived.
5. Confirm production pruning is scheduled with php artisan webhooks:prune before collecting ongoing events. Processed events default to 30 days. Backups have separate retention.
6. After approval, set MAIL_MAILER=resend and repeat cache rebuild and reload. Restart any persistent queue workers. Test one controlled inquiry reply and verify delivery. Review account verification and password reset restrictions separately.
7. To stop outgoing mail restore MAIL_MAILER=array, rebuild config, reload FPM and restart persistent workers. Review queued mail before reactivation. Revoke compromised keys immediately.

Provider references: https://resend.com/docs/dashboard/api-keys/permissions and https://resend.com/docs/webhooks/verify-webhooks-requests
