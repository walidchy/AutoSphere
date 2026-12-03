# Deployment preparation

The local browser demo uses synthetic data. The [implementation report](FINAL_REPORT.md) lists release blockers. Configure a separate production environment, database, object storage, and application credentials before handling real customer data.

## Application processes

1. Enable PHP PDO PostgreSQL and GD with WebP support. Enable EXIF for camera JPEG orientation. Install production Composer dependencies with `composer install --no-dev --optimize-autoloader`.
2. Build the frontend using `npm ci` and `npm run build`. Serve `frontend/dist` through a production web server with SPA route fallback.
3. Serve Laravel through PHP-FPM or equivalent managed Laravel hosting using `backend/public` as the document root. Route `/api` and `/sanctum` to Laravel on the same public origin as the React SPA.
4. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, a secret `APP_KEY`, database credentials, and `SANCTUM_STATEFUL_DOMAINS`. Set `SESSION_SECURE_COOKIE=true` under HTTPS. Keep `AUTOSPHERE_DEMO=false`.
5. Apply reviewed forward migrations using `php artisan migrate --force` after a backup. Warm Laravel caches with `php artisan optimize`. Restart queue workers after each release.
6. Run a database queue worker under a supervisor and invoke `php artisan schedule:run` every minute. Monitor `/up`, `/api/v1/ready`, worker liveness, and scheduler cadence.

Configure TLS, trusted proxy headers, security headers, log redaction, restricted database networking, and a pre-deployment permission review. Legal rental, sales, invoice, tax, refund, and privacy workflows require business review in the operating jurisdiction.

PostgreSQL application sessions use UTC. Staff and customer appointments display in the configured business time zone. Stored timestamps keep their original instants when upgrading an existing database.

Use a writable private PHP upload temp directory and turn off `display_errors` at the PHP runtime. Provision private application storage independently of the web root. Include the `marketing/` folder in private-volume backups so published image references can be restored with the database. Apply malware scanning and retention policies before accepting real operational documents.

## Recovery

Before a release, take a managed PostgreSQL snapshot and preserve previous app artifacts. For rollback, restore the prior app artifact with a compatible database schema. Test restores into a separate database and verify records, payments, deposit totals, booking overlaps, and private access before switching traffic. Review reconciliation with the business owner if billing or live reservations were affected. Keep private backups encrypted and access restricted.

## Environment verification

Run `php artisan autosphere:check --production` after migrations. It checks application settings and probes PostgreSQL, shared cache, queue tables, and private storage. Verify that an actual queue worker consumes jobs and check that your chosen email provider delivers a security email to a controlled test inbox. Email stays disabled until you set `AUTOSPHERE_EMAIL_ENABLED=true` and configure a supported mail transport. Once proven, set `AUTOSPHERE_REQUIRE_VERIFIED_EMAIL=true` to require customer email verification before writes.

Serve the SPA and Laravel on one HTTPS origin where possible. For a supported subdomain setup, list exact frontend origins in `CORS_ALLOWED_ORIGINS`, the first-party hosts in `SANCTUM_STATEFUL_DOMAINS`, and configure the session cookie domain to match the chosen deployment. Keep `FRONTEND_URL` aligned with the SPA and `APP_URL` with the public Laravel routes. Direct signed-verification URLs use the public Laravel origin.

Set `PRIVATE_STORAGE_ROOT` to a writable private volume shared by workers and application instances. Mount it outside all web roots. Use database-backed queue and session storage when running multiple instances, or provision another shared driver. For managed PostgreSQL over TCP, configure `DB_SSLMODE=verify-full` and set `DB_SSLROOTCERT` to the database provider’s CA certificate path. Configure authenticated database access, private cache access, and scheduled backups.

Use separate payment signing keys across sandbox and live environments. See [PAYMENTS.md](PAYMENTS.md) for mode and credential requirements.

The scheduler runs `fleet:notify-maintenance` hourly. `AUTOSPHERE_MAINTENANCE_NOTICE_DAYS` and `AUTOSPHERE_MAINTENANCE_NOTICE_KM` default to 14 days and 500 km. Set either lead window to zero to send at that target. Date checks use the configured business time zone. Delivery is in the staff inbox and tracked per order, recipient, and stage. Run `php artisan fleet:notify-maintenance` to verify the job on an isolated demo.
