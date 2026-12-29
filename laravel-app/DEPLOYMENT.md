# Production deployment checklist

Use `.env.production.example` as a key list, not as a populated file. Put real secrets in the hosting provider's environment or secret manager.

## Hosting and application setup

- Use PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `xml`, `zip`, and `gd`; Composer must be available during dependency installation. Node.js 22+ and npm are needed to build frontend assets.
- Serve only Laravel's `public/` directory over HTTPS. Give the PHP process write access to `storage/` and `bootstrap/cache/`. Keep `storage/app/private` outside the web root and on persistent storage.
- Set `APP_ENV=production`, `APP_DEBUG=false`, the final HTTPS `APP_URL`, and a new private `APP_KEY`. Enable secure session cookies.
- Configure an empty production MySQL database, then run migrations during release. Set up provider-managed database backups and a tested restore procedure.
- Build assets with `npm ci` and `npm run build`. Install PHP packages with `composer install --no-dev --optimize-autoloader`. Before serving traffic, run `php artisan migrate --force`, `php artisan optimize`, and `php artisan view:cache`.

## Hosting in a `reports` folder or subdomain

The deployment ZIP places the private Laravel application in `~/tricom-reports` and the web root in `~/public_html/reports`. The bootstrap sets Laravel's public path to that web root. If the URL is the subdomain `https://reports.tricom.co.ke`, set that folder as the subdomain's document root and use `APP_URL=https://reports.tricom.co.ke` with no extra `/reports` suffix. If the URL is instead `https://tricom.co.ke/reports`, use `APP_URL=https://tricom.co.ke/reports`.

1. Extract the ZIP into the cPanel account home directory so it creates `tricom-reports/` and `public_html/reports/` as siblings. Do not put `.env`, `vendor/`, `storage/`, or the Laravel source tree under `public_html`.
2. The included `public_html/reports/index.php` points to the private app directory by relative path. Keep `.htaccess` from the package and set the site document root to `public_html/reports` for a subdomain.
3. Configure the host's PHP version to 8.3 or newer for both web requests and command-line PHP. Run migrations and optimization commands from `~/tricom-reports`, and add the scheduler cron there.

If the hosting panel lets you set a document root specifically for this path, point it to the application's `public/` directory instead; that avoids copying public files and editing `index.php`.

## Data transfer

This checkout did not include the legacy `data/reports.sqlite` file described in older notes. The current SQLite file was initialized by migrations and then used during local setup; it is not a verified import of the old system database.

The current workbook baseline and mail attachments are in private local storage and are not included in Git. Decide which local data to move, then migrate the database and copy required private files securely to persistent production storage. Do not replace a production database with the local SQLite file.

## Email and scheduled work

- To email the daily workbook at 11:59 p.m. Nairobi time, set `DSR_REPORT_EMAILS` to comma-separated recipient addresses and verify SMTP delivery.
- Set SMTP host, port, encryption scheme, credentials, sender address, and sender name. Verify one controlled outbound email before enabling reminders.
- Set the reporting mailbox IMAP password in the production secret store and test a connect-only login from the host. Local authentication does not prove that the production host can reach the mail server.
- Register active report senders and branch mappings in `/admin/reporting`. Review and resolve the current local import exceptions before relying on the generated figures.
- Run Laravel's scheduler every minute using the hosting platform's scheduler or a supervised process. Confirm inbox polling and workbook generation in production logs after deployment.

## Go-live checks

- Set the director password during setup. Password creation and reset require at least 4 characters.
- Verify HTTPS login, role protections, workbook download, private attachment access, a controlled report import, outbound mail, inbox processing, scheduled backups, and restore access.
- Keep `storage/logs/laravel.log` or centralized logs available to the application operator.
