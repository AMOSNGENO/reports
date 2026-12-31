# Tricom Daily Sales Report

Production reporting app built with Laravel 13 and Livewire. The interface is Blade-rendered; it does not use React.

## Local setup

Requirements: PHP 8.3+, Composer, Node.js 22+, and npm.

```powershell
composer install
npm install
php artisan key:generate
php artisan migrate --force
npm run build
php artisan serve --host=127.0.0.1 --port=3000
```

Open `http://127.0.0.1:3000/login`. The first director can be created or reset from a local terminal with:

```powershell
php artisan dsr:setup-director
```

The password is requested interactively and is not written into the command history. Password creation and reset require at least 4 characters in all environments. Public registration is disabled. Branch reports are collected from email; the dashboard is for directors.

## Current local data

This checkout did not include the legacy `../data/reports.sqlite` file mentioned in older project notes, so its reports and identities were not imported. `database/database.sqlite` was initialized from migrations and then used during local setup. The imported DSR v2 starting workbook and received mail attachments are stored under private local storage and are not included in Git. Treat local data as a separate migration task before production.

## Production deployment

- Serve the `public/` directory through a PHP web server over HTTPS. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a strong `APP_KEY`, and writable `storage/` and `bootstrap/cache/` directories.
- Keep SQLite on persistent local storage with backups, or set `DB_CONNECTION` to a supported production database and run migrations during release.
- Configure the company SMTP host, port, scheme (`smtp` for STARTTLS or `smtps` for implicit TLS), username, password, `MAIL_FROM_ADDRESS`, and `MAIL_FROM_NAME` in the deployment environment. Set the director email addresses on active director accounts. SMTP secrets belong in the server secret store or environment, not in source control.
- Configure the reporting mailbox IMAP host, port, encryption, username, and password as `IMAP_*` environment variables. `REPORTING_MAILBOX` defaults to `auto@tricom.co.ke`. Keep secrets in the server environment, not source control.
- Set up Laravel's scheduler to run every minute (`php artisan schedule:run`). It checks the reporting inbox every minute and creates nightly SQLite backups, retaining the latest 30 days under `storage/app/private/backups/`.
- The director dashboard shows the previous day's sales report because today's sales are not complete. Each report is due by 11:59 p.m. East Africa Time on its report date; on Sundays only VIL is expected. At 12:05 a.m. EAT, the scheduler emails one reminder for each branch that missed the previous day's report to its active expected reporters (or its active business unit leader if no reporters are designated). Configure working SMTP settings and map staff email addresses in the director reporting console.
- Review `storage/logs/laravel.log` and configure centralized logs, HTTPS, firewall rules, and persistent storage for the hosting environment.
- See [`DEPLOYMENT.md`](DEPLOYMENT.md) and [`.env.production.example`](.env.production.example) for the deployment checklist and required production environment keys. Put real credentials in the host's secret manager; do not commit a populated environment file.

## Automated reporting

The director console at `/admin/reporting` manages sender email-to-staff/branch mappings, daily submission expectations, original-file review, and the retry/resolve queue. Directors can manually upload a historical report while IMAP access is being prepared. Originals are stored under Laravel's private local disk (`storage/app/private`), with SHA-256 hashes and message metadata retained for audit.

The same console can import a previously generated DSR v2 workbook (`Sales`, `GP`, and `Analysis` sheets) as the starting workbook for future builds. New report data replaces matching dates and missing values remain `NIL`/`NONE` according to the workbook rules. Source branch reports should still be uploaded through the separate manual report import.

The inbox worker runs from `reports:process-inbox`; the scheduler checks unread messages in the dedicated reporting mailbox every minute, regardless of subject. It identifies report type and branch from attachment contents where possible, stores supported attachments, and flags reports whose branch cannot be identified for review. Sender mapping is optional when a supported attachment identifies its branch; mappings associate senders with staff records and reminders. Register the Laravel scheduler with the hosting cron once per minute:

```cron
* * * * * cd /path/to/laravel-app && php artisan schedule:run >> /dev/null 2>&1
```

For local Windows development, keep `php artisan schedule:work` running in a separate terminal to poll the mailbox automatically. To check immediately, run `php artisan reports:process-inbox` from the Laravel app folder. When an attachment creates report data, inbox processing now rebuilds the downloadable workbook immediately; the result is available from the director dashboard's **Download Excel** link. Previously read messages are not polled; mark an unprocessed message unread in the reporting mailbox before checking again.

The authenticated director dashboard rebuilds the latest Excel workbook when opened, and `reports:build-workbook` refreshes it every minute when Laravel's scheduler is running. It uses the attached `resources/templates/dsr-v2-template.xlsx` layout: `Sales`, `GP`, and `Analysis`. Existing workbook figures are retained as a baseline; emailed daily sales reports replace matching branch and date entries, while Sage profit is added to `GP` when a one-day Sage Sales Analysis report identifies a branch by project code. Month-to-date device counts update `Analysis`.

Set `DSR_REPORT_EMAILS` in the server environment to one or more comma-separated recipients to email the same-day workbook (named YYMMDD, e.g. `261231 DSR.xlsx`) each day at 10:30 p.m. Africa/Nairobi time. Configure and verify the `MAIL_*` SMTP settings before enabling delivery.

## MySQL production database

Local development uses SQLite. This checkout did not include the legacy SQLite database, so the current database is not a migration of the previous system. For a fresh MySQL production database, create an empty `utf8mb4` database and configure the server environment (never commit production credentials):

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tricom_reports
DB_USERNAME=tricom_app
DB_PASSWORD=use-the-host-secret-store
```

Then run `php artisan migrate --force` during deployment. The migrations create the reporting schema and seed the current branch/report-type catalogue. If moving local development records to MySQL, use a controlled database migration/import and verify counts before switching traffic; do not treat this as the previous system's data or point production at the local SQLite file. MySQL backups must be configured through the hosting provider (the included nightly file backup is SQLite-only).

## Remaining deployment inputs

SMTP credentials are not configured locally. IMAP authentication was verified from this development machine, but the production host must be tested independently. Register each report sender in the director console, review unresolved local import exceptions, and send a controlled test email before enabling production reminders.

Deploy behind HTTPS with `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a private `APP_KEY`, and writable `storage/` and `bootstrap/cache/`. Install PHP 8.3+, PDO MySQL, `mbstring`, `fileinfo`, `openssl`, `xml`, and `zip`; use a VPS if the cPanel account cannot provide the required PHP extensions, persistent private storage, or scheduled cron jobs. Keep `storage/app/private` out of the web root and configure provider-managed MySQL backups and log retention.

Branches do not have a dashboard or direct report entry; their attachments are collected from the reporting mailbox. Director exports, source attachment downloads, and exception management are protected by authentication and director role checks.
