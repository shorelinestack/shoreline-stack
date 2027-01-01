# SLS-15 admin email digest

The studio inbox receives counts of new inquiries, estimates sent or revised, decisions, revision requests and comments. Draft edits do not count. Customer email, account security, replies and in-app notifications continue immediately.

## Enable after release

1. Deploy the reviewed release with ADMIN_DIGEST_MINUTES unset or 0. This preserves immediate delivery until the scheduler is running. Confirm the admin_digest_counts migration is applied.
2. In /srv/shoreline-portal/current run the commands below as shoreline. Confirm the production mailer is resend, the studio inbox is correct and the cache supports locks. Avoid displaying API keys.

    php artisan migrate:status
    php artisan schedule:list
    php -r '$c=require "bootstrap/cache/config.php"; echo $c["mail"]["default"]," ",$c["mail"]["studio"]," ",$c["cache"]["default"],PHP_EOL;'

3. Check for an existing scheduler with crontab -l as shoreline and review system cron and systemd timers. Use one scheduler only. If none exists, add the following line to the shoreline user crontab using crontab -e. This also runs other scheduled tasks, including the daily webhook retention job. Review schedule:list before enabling.

    * * * * * cd /srv/shoreline-portal/current && /usr/bin/php artisan schedule:run >> /srv/shoreline-portal/shared/storage/logs/scheduler.log 2>&1

4. Verify scheduler execution in the log. Set ADMIN_DIGEST_MINUTES=30 in /srv/shoreline-portal/shared/.env. As shoreline run php artisan config:cache and php artisan schedule:list. Verify studio:admin-digest appears every 30 minutes. Reload php8.4-fpm as root.
5. Submit two test requests with an address you control. Expect immediate customer confirmations and one summary at the next half hour containing the new inquiry count. Verify the next quiet interval sends nothing. Check provider delivery events and daily quota. Do not submit test data on behalf of real customers.

## Operating notes

Supported minutes are 15, 30, 60, 120, 240, 720 and 1440. Other values keep immediate admin alerts. At 30 minutes up to 48 scheduled summaries can go out per day. This is not a global quota. Other messages and manual runs share the allowance.

Only counts are retained. A delivery exception leaves counts for retry. Check logs and provider events before manually running php artisan studio:admin-digest. A manual run sends any pending summary now. A process crash after provider acceptance but before the counts are cleared could cause a duplicate. If collection fails, existing individual admin alerts fall back to immediate delivery.

To disable, set ADMIN_DIGEST_MINUTES=0, rebuild config and reload PHP as above. Flush pending counts once with the manual command after confirming the mailer. Leave shared scheduling intact.
