# DSR deployment package

This package contains the Laravel application source and built browser assets. PHP dependencies are installed from composer.lock on the server. It intentionally excludes `.env`, the local SQLite database, uploaded email attachments, generated reports, and local logs.

## Server requirements

- PHP 8.3 or newer with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `PDO`, `pdo_sqlite` (or configure MySQL), `session`, `tokenizer`, `xml`, and `zip`.
- A web server whose document root points to this package's `public/` directory.
- Writable `storage/` and `bootstrap/cache/` directories.
- A persistent database and persistent private storage. For SQLite, keep `database/database.sqlite` on persistent storage. For MySQL, set the standard `DB_*` variables before running migrations.
- A cron or scheduler process that runs Laravel's scheduler every minute.

## First deployment

1. Upload and extract the ZIP outside the web root, then point the site document root to the extracted `public/` folder. Enable HTTPS.
2. Copy `.env.example` to `.env`. Set `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL`, and a unique `APP_KEY`. Set `APP_KEY` with `php artisan key:generate` on the server.
3. Set valid `IMAP_*` values in the hosting provider's secret manager or `.env`, including the rotated reporting-mailbox password. Configure `MAIL_*` if email notifications are required. To email the workbook at 11:59 p.m. Nairobi time, set `DSR_REPORT_EMAILS` to comma-separated recipient addresses and verify SMTP delivery first. Never publish `.env` or put it in `public/`.
4. Run `composer install --no-dev --optimize-autoloader` in the extracted app directory. Run `php artisan migrate --force`. This ZIP contains an empty SQLite database file for a fresh installation; migrations create the reporting tables and branch catalogue.
5. Create the first director with `php artisan dsr:setup-director`. The command asks for the username and password interactively. The application currently requires passwords of at least four digits.
6. Set directory permissions, configure HTTPS, and run `php artisan optimize` after environment variables are set.
7. Add a cron entry that runs once a minute:

   ```cron
   * * * * * cd /path/to/extracted-app && php artisan schedule:run >> /dev/null 2>&1
   ```

8. Send a controlled email with a supported report attachment to the reporting mailbox. Confirm the message appears in `/admin/reporting` and the workbook updates at `/dashboard`.

## Important

This ZIP is prepared for upload; it has not been published to a hosting provider. Mailbox connectivity failed during the local pre-deployment check, so verify the rotated IMAP credentials from the server before relying on automatic updates. The ZIP does not contain local users or reports; create the initial director and migrate existing data separately if the production site needs historical records.

