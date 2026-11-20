# Daily Sales Report System

The production app is the Laravel 13 + Livewire application in [`laravel-app`](laravel-app/README.md). It is server rendered and does not use React.

## Run locally

From PowerShell in `laravel-app`:

```powershell
php artisan serve --host=127.0.0.1 --port=3000
```

Open <http://127.0.0.1:3000/login>. The Laravel database is `laravel-app/database/database.sqlite` and contains the imported branch reports and revisions. The original Node app and `data/reports.sqlite` remain in the workspace as a rollback copy; new Laravel submissions are stored in the Laravel database.

See [`laravel-app/README.md`](laravel-app/README.md) for setup, production hosting, director access, email configuration, scheduled backups, and migrations.
# -Tricom-Technologies-Sales-operations-
