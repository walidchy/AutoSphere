<?php

namespace App\Console\Commands;

use App\Services\CardGateway;
use App\Services\CustomerUpdates;
use App\Services\MediaImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReleaseCheck extends Command
{
    protected $signature = 'autosphere:check {--production : Apply production readiness settings checks}';

    protected $description = 'Check required AutoSphere settings and local service connectivity';

    public function handle(CardGateway $card): int
    {
        $failed = 0;
        $check = function (string $label, callable $probe) use (&$failed) {
            try {
                $passed = (bool) $probe();
            } catch (Throwable) {
                $passed = false;
            }
            $passed ? $this->info('PASS '.$label) : $this->error('FAIL '.$label);
            if (!$passed) {
                $failed++;
            }
        };
        $check('Application encryption key', fn () => filled(config('app.key')));
        $check('PostgreSQL connection and migrations', fn () => DB::getDriverName() === 'pgsql'
            && DB::selectOne('select 1 as alive')->alive && Schema::hasTable('notifications') && Schema::hasTable('card_checkouts')
            && Schema::hasTable('vehicle_transfers') && Schema::hasColumn('branches', 'opening_hours')
            && Schema::hasColumn('bookings', 'requested_category_id') && Schema::hasTable('media_assets')
            && Schema::hasTable('delivery_zones') && Schema::hasColumn('bookings', 'transport_progress'));
        $check('GD with WebP image processing', MediaImages::supported(...));
        $check('Session table', fn () => config('session.driver') !== 'database' || Schema::hasTable(config('session.table')));
        $check('Database queue and failed jobs tables', fn () => config('queue.default') !== 'database'
            || (Schema::hasTable('jobs') && Schema::hasTable('failed_jobs')));
        $check('Cache round trip', function () {
            $key = 'autosphere:doctor:'.bin2hex(random_bytes(8));
            Cache::put($key, 'ok', 10);
            try {
                return Cache::get($key) === 'ok';
            } finally {
                Cache::forget($key);
            }
        });
        $check('Private storage write and read', function () {
            $storage = Storage::disk('local');
            $path = 'healthcheck/'.bin2hex(random_bytes(8));
            try {
                return $storage->put($path, 'ok') && $storage->get($path) === 'ok';
            } finally {
                $storage->delete($path);
            }
        });
        if ($this->option('production')) {
            $check('Production mode with debug and demo off', fn () => app()->isProduction() && !config('app.debug') && !config('autosphere.demo'));
            $check('HTTPS URLs and secure session cookies', fn () => str_starts_with(config('app.url'), 'https://')
                && str_starts_with(config('card.frontend_url'), 'https://') && config('session.secure'));
            $check('Explicit HTTPS CORS origins', fn () => collect(config('cors.allowed_origins'))->every(fn (string $origin) => str_starts_with($origin, 'https://')));
            $check('Verification email transport configured', fn () => !config('autosphere.require_verified_email') || CustomerUpdates::mailEnabled());
            $check('Payment mode and matching Stripe credentials', fn () => config('card.mode') === 'off' || $card->mode() === 'live');
        }
        $this->line('Run separate provider, mail delivery, queue-worker and backup restoration checks in the target environment.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
