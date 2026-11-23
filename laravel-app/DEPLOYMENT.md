# Production deployment checklist

Use `.env.production.example` as a key list, not as a populated file. Put real secrets in the hosting provider's environment or secret manager.

## Hosting and application setup

- Use PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `xml`, `zip`, and `gd`; Composer must be available during dependency installation. Node.js 22+ and npm are needed to build frontend assets.
- Serve only Laravel's `public/` directory over HTTPS. Give the PHP process write access to `storage/` and `bootstrap/cache/`. Keep `storage/app/private` outside the web root and on persistent storage.
- Set `APP_ENV=production`, `APP_DEBUG=false`, the final HTTPS `APP_URL`, and a new private `APP_KEY`. Enable secure session cookies.
- Configure an empty production MySQL database, then run migrations during release. Set up provider-managed database backups and a tested restore procedure.
- Build assets with `npm ci` and `npm run build`. Install PHP packages with `composer install --no-dev --optimize-autoloader`. Before serving traffic, run `php artisan migrate --force`, `php artisan optimize`, and `php artisan view:cache`.

## Data transfer

This checkout did not include the legacy `data/reports.sqlite` file described in older notes. The current SQLite file was initialized by migrations and then used during local setup; it is not a verified import of the old system database.

The current workbook baseline and mail attachments are in private local storage and are not included in Git. Decide which local data to move, then migrate the database and copy required private files securely to persistent production storage. Do not replace a production database with the local SQLite file.

## Email and scheduled work

- Set SMTP host, port, encryption scheme, credentials, sender address, and sender name. Verify one controlled outbound email before enabling reminders.
- Set the reporting mailbox IMAP password in the production secret store and test a connect-only login from the host. Local authentication does not prove that the production host can reach the mail server.
- Register active report senders and branch mappings in `/admin/reporting`. Review and resolve the current local import exceptions before relying on the generated figures.
- Run Laravel's scheduler every minute using the hosting platform's scheduler or a supervised process. Confirm inbox polling and workbook generation in production logs after deployment.

## Go-live checks

- Reset the director password to a unique strong password. Production password creation and reset require 12+ characters with uppercase and lowercase letters, a number, and a symbol.
- Verify HTTPS login, role protections, workbook download, private attachment access, a controlled report import, outbound mail, inbox processing, scheduled backups, and restore access.
- Keep `storage/logs/laravel.log` or centralized logs available to the application operator.
