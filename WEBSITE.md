# Shoreline Stack local preview

The Laravel 12 application lives at the project root. The public web root must be public/ only. The local preview uses SQLite. No domain, DNS or mail settings were changed.

## Run locally

This workspace has dependencies, a local app key and migrations installed. From the project root on this PC run the following if the server is stopped.

    php -d extension=pdo_sqlite -S 127.0.0.1:8170 -t public

After editing Vue or CSS, run npm run build. Run the feature suite with php -d extension=pdo_sqlite vendor/bin/phpunit --testsuite Feature. The tests use an isolated in-memory database.

For a fresh checkout install PHP 8.2+ dependencies with Composer and run npm ci. Copy .env.example to .env and generate an application key with php artisan key:generate. Configure a dedicated database. For MySQL use DB_CONNECTION=mysql and set host, port, database, username and password in .env. Run php artisan migrate and npm run build. MySQL has not been tested on this machine.

## Review requests

Sign up locally and note the account number on the portal. Grant access only to your own verified account ID from a trusted terminal. Email addresses are not verified yet. Replace 123 with your own ID.

    php -d extension=pdo_sqlite artisan studio:inbox 123

Refresh /portal and open Studio inbox. Append --revoke to the command to remove access. Requests are stored locally. Follow-up, meeting confirmations and scheduling are manual. Guest requests stay separate from account history. Any submissions made in the old prototype remain in private/leads.jsonl if present.

## Add portfolio items

In resources/js/en.js, populate projects with approved objects. For each project provide a title, a short description of the problem and result, and a URL to an available demo or case study. Use fictional data for demos and identify them as such. Example structure only:

    { title: 'Example dashboard demo', description: 'Fictional data showing weekly order totals.', url: '/demos/example/' }

Publish the demo separately at the given URL. Testimonials take quote and name fields. Add repo and download URLs only after publication. Entries without a demo URL appear as planned on /portfolio and stay off the homepage. Empty testimonial arrays hide the reviews section. Rebuild the frontend after edits.

## Before a public launch

Configure production hosting, HTTPS, MySQL, backups, secure session settings, account verification and password recovery. Review privacy and service terms. Connect transactional email, calendar availability and meeting creation. Billing, estimates, file sharing, messaging, full administration and reward automation are future work. Pricing displays are informational.
