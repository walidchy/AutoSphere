# AutoSphere

**Vehicle rental, sales, and fleet operations in one application.** AutoSphere pairs a public marketplace and customer portal with a branch-scoped staff workspace. It uses React and TypeScript, a Laravel API, and PostgreSQL to coordinate real vehicle availability.

[Quick start](#quick-start) · [Demo accounts](#demo-accounts) · [Screenshots](#screenshots) · [Implementation report](docs/FINAL_REPORT.md) · [Portfolio entry](https://walidchyboub.com/projects/autosphere/)

![AutoSphere share picture: a Mercedes-Benz G 63 on a dark stage](frontend/public/share.jpg)

## Review a rental

Start with a branch and date range. Compare the catalog with the quote at booking review, then inspect reservations in the customer view. Staff can check the corresponding fleet at their branch.

![Vehicle reservation review](docs/screenshots/booking-review.png)

## Explore the application

| Area | Highlights |
| --- | --- |
| Marketplace | Rental and sales listings, filters, comparison, favorites, vehicle photo galleries, guides, and reviews |
| Rentals | One-way and vehicle-class reservations, hourly and multi-day pricing, branch hours, fixed-zone delivery and collection, expiring holds, inspections, and invoices |
| Sales | Inquiries, test drives scheduled within branch hours, revisioned quotations, purchase deposits, balances, refunds, and receipts |
| Operations | Fleet dashboard, availability calendar, maintenance work orders and reminders, branch transfers, staff permissions, audit logs, Ctrl+K search, financial reporting, content editing, and a media library |
| Customer portal | Booking and payment history, private documents, notifications, support, and account preferences |

AutoSphere is available as a local portfolio demo with **54 sample vehicles of 20 models across three fictional branches**. Every model has a studio picture and a photo on the road, and the sample week behind the dashboards (cars out, handovers ahead, two cars in the workshop) is synthetic. The interface includes English, French, and Arabic flows with Arabic RTL layouts. The [implementation report](docs/FINAL_REPORT.md) tracks coverage and remaining production work.

Rental and sales results can be shared by URL. Applying filters keeps any linked year, seat count, minimum price, and mileage limit. **Clear filters** resets the search.

## Screenshots

| Home | Rental catalogue |
| --- | --- |
| ![Home page with a car on stage, search and the fleet](docs/screenshots/homepage.png) | ![Catalogue with vehicle types, filters and results](docs/screenshots/rental-marketplace.png) |

| Operations dashboard | Finance |
| --- | --- |
| ![Fleet in use on a dial, pickups and returns per day, next handovers and fleet by branch](docs/screenshots/operations-dashboard.png) | ![Receipts, deposits and expenses with receipts by month](docs/screenshots/financial-dashboard.png) |

[Rental quote](docs/screenshots/booking-review.png) · [Customer portal](docs/screenshots/customer-overview.png) · [Fleet inventory](docs/screenshots/fleet-inventory.png) · [Vehicle editor](docs/screenshots/vehicle-editor.png) · [Mobile booking](docs/screenshots/mobile-booking.png) · [Screenshot gallery](docs/screenshots/)

## Design

The interface borrows from a car studio: asphalt, light grey and one signal colour. The light bar on the nose of a car is its signature. It ignites while the site opens, marks the current page and lights up behind a car. Headings use Barlow Condensed, text uses Barlow and Arabic uses Cairo, all served with the site. Styles live in `frontend/src/styles/` (`base.css`, `site.css`, `workspace.css`).

## Quick start

**Requirements** are PHP 8.2 or later with PDO PostgreSQL and GD with WebP support, Composer, PostgreSQL, and Node.js. This checkout is verified with PostgreSQL 18 and Node.js 26. PHP EXIF support preserves orientation in camera JPEG uploads. [PHP GD installation](https://www.php.net/manual/en/image.installation.php)

Clone the project and check the PHP CLI before installing dependencies.

```sh
git clone https://github.com/walidchy/AutoSphere.git
cd AutoSphere
php --ri pdo_pgsql
php --ri gd
```

Check that GD lists WebP support. If an extension is missing, run `php --ini` to find the CLI configuration. The media tests need GD even when the web server has its own PHP configuration.

1. Connect to PostgreSQL as a database administrator. On a fresh development instance, the following `psql` commands create the role and database named in the environment template. Skip any object that already exists. The migrations need the PostgreSQL `btree_gist` extension.

   ```sql
   CREATE ROLE autosphere LOGIN;
   \password autosphere
   CREATE DATABASE autosphere_demo OWNER autosphere;
   ```

2. Copy `backend/.env.example` to `backend/.env`. Set `DB_PASSWORD` to the role password, verify the other `DB_*` settings, `AUTOSPHERE_DEMO=true`, and a local `AUTOSPHERE_DEMO_PASSWORD` of at least 12 characters.
3. From the repository root, install and seed the application.

   ```sh
   cd backend
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan autosphere:check
   cd ../frontend
   npm ci
   ```

4. Start the API and frontend in separate terminals.

   | Directory | Command |
   | --- | --- |
   | `backend/` | `php artisan serve --host=127.0.0.1 --port=8000` |
   | `frontend/` | `npm run dev -- --host 127.0.0.1` |

5. Open [http://127.0.0.1:5173](http://127.0.0.1:5173). Vite proxies API and session requests to Laravel. Set `AUTOSPHERE_API_URL` if Laravel uses a different port, and include the SPA host and port in `SANCTUM_STATEFUL_DOMAINS`.

Run `php artisan schedule:work` from `backend/` to test hold expiration and pickup reminders. Use `php artisan queue:work` when testing queued jobs.

### Demo accounts

| Role | Email |
| --- | --- |
| Customer | `customer@autosphere.test` |
| Owner | `owner@autosphere.test` |
| Rental agent | `rental.agent@autosphere.test` |

All demo accounts use the password configured in your ignored `backend/.env`. Demo seeding requires an explicitly named `*_demo` database and leaves existing seeded records intact.

Fresh demo databases include one delivery and collection zone per sample branch. To try it with an existing demo, sign in as owner and add a zone under **Delivery zones**. The postal prefix controls eligibility, and the configured travel time reserves the vehicle before delivery and after collection.

To try maintenance, sign in as owner and open **Fleet maintenance**, or use a vehicle’s **Maintenance** link in Fleet inventory. Schedule a work order to reserve workshop time. Starting work takes the vehicle out of service, and approving its release records the inspection, mileage, and parts and labor costs.

Fresh demo databases include a service reminder under **Notifications** for the owner and Casablanca fleet staff. For your own work orders, enter a next service date or mileage at release. The scheduler evaluates service targets hourly, and `php artisan fleet:notify-maintenance` runs the check immediately.

<details>
<summary>Windows upload setup</summary>

If the PHP development server reports an unwritable upload directory, run the following from the repository root. Enable GD in the PHP configuration used by your development server and test runner.

```powershell
$uploadDir = New-Item -ItemType Directory -Path '.local/php-uploads' -Force
Set-Location backend/public
$router = '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
php -d ('upload_tmp_dir=' + $uploadDir.FullName) -d display_errors=0 -S 127.0.0.1:8000 $router
```

</details>

## Check booking capacity

Run the Laravel suite against a disposable PostgreSQL database with `btree_gist` available. A passing frontend suite only checks the client. The [CI configuration](.github/workflows/check.yml) shows the separate API and frontend jobs. Keep payment credentials out of local booking exercises.

[Fleet inventory](https://walidchyboub.com/projects/autosphere/#screen/6)

## Development and verification

| Directory | Purpose | Checks |
| --- | --- | --- |
| `backend/` | Laravel API, PostgreSQL migrations, queues, and business rules | `php artisan test` |
| `frontend/` | React SPA, public routes, customer portal, and staff workspace | `npm run lint`, `npm test`, `npm run build` |
| `frontend/e2e/` | Chromium customer and staff journeys | `npm run test:e2e` |
| `docs/` | API, deployment, payment setup, and implementation evidence | [Implementation report](docs/FINAL_REPORT.md) |

PHPUnit requires an isolated `autosphere_test` database. For Playwright, migrate and seed a fresh `autosphere_browser_demo` database, point Laravel at it, and run `npx playwright install chromium` from `frontend/` if needed. Export `AUTOSPHERE_DEMO_PASSWORD` and `AUTOSPHERE_E2E_URL` for the browser runner. Set `AUTOSPHERE_BROWSER_CHANNEL=chrome` to use an installed Chrome.

AutoSphere uses PostgreSQL exclusion constraints and transaction locks to protect booking capacity, including concurrent requests for a vehicle class. The card integration is disabled by default and has local test coverage for signed webhooks, settlement, cancellation, and refunds. Hosted payment verification, real email, and public deployment remain deferred.

[API reference](docs/API.md) · [Deployment](docs/DEPLOYMENT.md) · [Payments](docs/PAYMENTS.md) · [Security](SECURITY.md) · [Photography credits](docs/PHOTO_CREDITS.md)
