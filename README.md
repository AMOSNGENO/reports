# Daily Sales Report System

The production app is the Laravel 13 + Livewire application in [`laravel-app`](laravel-app/README.md). It is server rendered and does not use React.

## Run locally

From PowerShell in `laravel-app`:

```powershell
php artisan serve --host=127.0.0.1 --port=3000
```

Open <http://127.0.0.1:3000/login>. The Laravel database is `laravel-app/database/database.sqlite`. This checkout did not include the legacy `data/reports.sqlite` file, so its reports and identities were not imported; see the Laravel README for the current local data state and deployment notes.

See [`laravel-app/README.md`](laravel-app/README.md) for setup, production hosting, director access, email configuration, scheduled backups, and migrations.
# -Tricom-Technologies-Sales-operations-
