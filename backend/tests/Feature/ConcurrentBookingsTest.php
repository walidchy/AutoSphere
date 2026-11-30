<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentBookingsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_two_independent_processes_cannot_reserve_the_same_vehicle(): void
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Main', 'city' => 'Tangier', 'address' => 'Test address']);
        $category = DB::table('categories')->insertGetId(['name' => 'Compact', 'slug' => 'compact']);
        $vehicle = Vehicle::create(['branch_id' => $branch, 'category_id' => $category, 'reference' => 'CONCURRENT-V1',
            'slug' => 'concurrent-vehicle', 'brand' => 'Dacia', 'model' => 'Sandero', 'year' => 2024,
            'daily_rate' => 35000, 'published' => true]);
        $customers = User::factory(2)->create();
        $pickup = CarbonImmutable::now(config('autosphere.timezone'))->addDays(2)->setTime(12, 0);
        $base = ['vehicle_id' => $vehicle->id, 'branch_id' => $branch, 'return_branch_id' => $branch,
            'starts_at' => $pickup->format('Y-m-d\TH:i'), 'ends_at' => $pickup->addDay()->format('Y-m-d\TH:i'),
            'expected_total' => 35000, 'expected_deposit' => 0, 'payment_method' => 'at_agency', 'phone' => '+212 000 000 000'];
        $status = $this->runWorkers($customers, $base, fn () => Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail());
        $this->assertSame(['201', '409'], $status);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('allocations', 1);
    }

    public function test_concurrent_class_reservations_commit_only_the_available_physical_capacity(): void
    {
        $branch = DB::table('branches')->insertGetId(['name' => 'Main', 'city' => 'Tangier', 'address' => 'Test address']);
        $category = DB::table('categories')->insertGetId(['name' => 'Compact', 'slug' => 'compact', 'class_reservations' => true]);
        foreach (range(1, 2) as $number) {
            Vehicle::create(['branch_id' => $branch, 'category_id' => $category, 'reference' => 'CLASS-'.$number,
                'slug' => 'class-vehicle-'.$number, 'brand' => 'Dacia', 'model' => 'Sandero', 'year' => 2024,
                'daily_rate' => 35000, 'published' => true]);
        }
        $pickup = CarbonImmutable::now(config('autosphere.timezone'))->addDays(2)->setTime(12, 0);
        $base = ['class_category_id' => $category, 'branch_id' => $branch, 'return_branch_id' => $branch,
            'starts_at' => $pickup->format('Y-m-d\TH:i'), 'ends_at' => $pickup->addDay()->format('Y-m-d\TH:i'),
            'expected_total' => 35000, 'expected_deposit' => 0, 'payment_method' => 'at_agency', 'phone' => '+212 000 000 000'];
        $status = $this->runWorkers(User::factory(3)->create(), $base,
            fn () => DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["class-reservation:$category:$branch"]));
        $this->assertSame(['201', '201', '409'], $status);
        $this->assertDatabaseCount('allocations', 2);
        $this->assertSame(2, DB::table('bookings')->where('requested_category_id', $category)->distinct()->count('vehicle_id'));
    }

    private function runWorkers($customers, array $base, callable $lock): array
    {
        $workers = $customers->map(fn (User $customer) => new Process([
            PHP_BINARY, base_path('tests/fixtures/attempt-booking.php'), (string) $customer->id,
            base64_encode(json_encode([...$base, 'request_key' => Str::uuid()->toString()], JSON_THROW_ON_ERROR)),
        ], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'autosphere_test'], timeout: 30));
        // Each worker reaches the service while the test transaction still has the lock.
        DB::beginTransaction();
        try {
            $lock();
            foreach ($workers as $worker) {
                $worker->start();
            }
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn (string $type, string $output) => str_contains($output, 'ready')), $worker->getErrorOutput());
            }
        } finally {
            DB::rollBack();
        }
        $status = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $lines = explode(PHP_EOL, trim($worker->getOutput()));
            $status[] = end($lines);
        }
        sort($status);

        return $status;
    }
}
