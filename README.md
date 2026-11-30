# AutoSphere

AutoSphere is a vehicle rental and sales marketplace with a customer portal and a branch-scoped operations workspace. The current build runs locally against PostgreSQL. See the [implementation report](docs/FINAL_REPORT.md) and [progress log](PROGRESS.md) for verified workflows and remaining scope.

## Local setup

Use PHP 8.2 or newer with PDO PostgreSQL, Composer, PostgreSQL, and a Node version supported by the frontend lockfile. The project was developed with PHP 8.2, PostgreSQL 18, and Node 26. Native installations are sufficient.

1. In PostgreSQL, create a dedicated development role and two empty databases owned by that role, `autosphere_demo` and `autosphere_test`. The rental migration uses PostgreSQL's `btree_gist` extension.
2. In `backend/`, copy `.env.example` to `.env` and set the dedicated PostgreSQL connection details. Use a strong, local-only demo password. Set `AUTOSPHERE_DEMO=true` and `AUTOSPHERE_DEMO_PASSWORD` to that password.
3. Run the backend setup.

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate --seed
   ```

4. In `frontend/`, run `npm ci`.

The demo includes fictional branches, 54 vehicles, rental history, and accounts. Sign in at `owner@autosphere.test`, `customer@autosphere.test`, or `rental.agent@autosphere.test` using the password you set. The demo seeder requires a database ending in `_demo`, rejects production, and leaves previously seeded databases intact.

For a fresh installation outside demo mode, set `AUTOSPHERE_DEMO=false`, run migrations without seeding, and provision the first owner with `php artisan autosphere:create-owner`.

Run `php artisan autosphere:check` in the backend to confirm the database, migration tables, cache, sessions, queues, and private storage. Hosted card and SMTP credentials are optional for the local demo. See [payment setup](docs/PAYMENTS.md) and [deployment configuration](docs/DEPLOYMENT.md).

The synthetic Compact category supports class reservations. The owner can enable or disable other categories in Business settings. A class reservation assigns an available vehicle at the pickup branch when the request is saved.

## Daily startup

Run these in separate terminals.

| Directory | Command |
| --- | --- |
| `backend/` | `php artisan serve --host=127.0.0.1 --port=8000` |
| `backend/` | `php artisan schedule:work` |
| `frontend/` | `npm run dev -- --host 127.0.0.1` |

Open [AutoSphere locally](http://127.0.0.1:5173). Vite proxies `/api` and `/sanctum` to port 8000. Set `AUTOSPHERE_API_URL` before starting Vite if you use a different API port. Allow the frontend origin in `SANCTUM_STATEFUL_DOMAINS`. Laravel's scheduler releases expired holds and marks overdue rentals.

### Windows upload configuration

PHP needs a writable private upload temp directory. If the development server prints request startup notices during uploads, start it from the repository root using PowerShell.

```powershell
$uploadDir = New-Item -ItemType Directory -Path '.local/php-uploads' -Force
Set-Location backend/public
$router = '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
php -d ('upload_tmp_dir=' + $uploadDir.FullName) -d display_errors=0 -S 127.0.0.1:8000 $router
```

## Verification

Run `php artisan test` from `backend/` and `npm run lint`, `npm test`, and `npm run build` from `frontend/`. PHPUnit targets `autosphere_test` and exercises real PostgreSQL locks and constraints. Use a dedicated test server and user if the development connection can reach other databases.

For Playwright, create a separate `autosphere_browser_demo` database and migrate and seed only that database. Start Laravel with `DB_DATABASE=autosphere_browser_demo`, then point Vite at that API. Export `AUTOSPHERE_DEMO_PASSWORD` and `AUTOSPHERE_E2E_URL` for the test runner. From `frontend/`, run `npx playwright install chromium` if Chromium is unavailable, then `npm run test:e2e`. Set `AUTOSPHERE_BROWSER_CHANNEL=chrome` to use installed Chrome, or `AUTOSPHERE_SCREENSHOTS` to save selected screenshots.

See the [API reference](docs/API.md), [deployment notes](docs/DEPLOYMENT.md), [security notes](SECURITY.md), and [photo credits](docs/PHOTO_CREDITS.md).
