<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenanceReminders;
use App\Services\Pricing;
use App\Services\RentalDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('AUTOSPHERE_DEMO_PASSWORD');
        if (!app()->environment('local', 'testing') || !config('autosphere.demo')
            || !str_ends_with(DB::connection()->getDatabaseName(), '_demo')
            || !is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Demo seeding requires a dedicated *_demo database and an explicit demo password of at least 12 characters.');
        }

        DB::transaction(function () use ($password) {
            $this->seedEditorial(now());
            if (DB::table('site_content')->where('key', 'demo_initialized')->exists()) {
                return;
            }
            $now = now();
            $branches = [];
            foreach ([
                ['Casablanca', 'Casablanca Marina', 'Marina district · fictional agency', '33.606500', '-7.624100'],
                ['Marrakech', 'Marrakech Guéliz', 'Guéliz district · fictional agency', '31.638300', '-8.010600'],
                ['Tangier', 'Tangier Bay', 'Bay district · fictional agency', '35.778400', '-5.799300'],
            ] as [$city, $name, $address, $latitude, $longitude]) {
                $branches[] = DB::table('branches')->insertGetId(compact('city', 'name', 'address', 'latitude', 'longitude') + ['created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($branches as $index => $branch) {
                DB::table('delivery_zones')->insert([
                    'branch_id' => $branch, 'name' => 'City centre (demo)', 'postal_prefix' => ['20', '40', '90'][$index],
                    'delivery_fee' => 15000, 'collection_fee' => 10000, 'travel_minutes' => 30,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $categories = [];
            foreach (['sports' => 'Sports cars', 'suv' => 'SUVs', 'luxury' => 'Luxury', 'electric' => 'Electric', 'economy' => 'Economy',
                'bicycles' => 'Bicycles', 'sedan' => 'Sedans', 'hybrid' => 'Hybrids', 'vans' => 'Vans', 'scooters' => 'Scooters',
                'motorcycles' => 'Motorcycles', 'utility' => 'Utility', 'compact' => 'Compact'] as $slug => $name) {
                $categories[$slug] = DB::table('categories')->insertGetId(compact('name', 'slug') + [
                    'class_reservations' => $slug === 'compact', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $accounts = [];
            foreach (['owner' => 'Demo Owner', 'rental_agent' => 'Demo Rental Agent', 'sales_agent' => 'Demo Sales Agent', 'accountant' => 'Demo Accountant',
                'fleet_manager' => 'Demo Fleet Manager', 'branch_manager' => 'Demo Branch Manager', 'content_manager' => 'Demo Content Manager', 'customer' => 'Demo Customer'] as $role => $name) {
                $accounts[$role] = (new User)->forceFill([
                    'name' => $name, 'email' => str_replace('_', '.', $role).'@autosphere.test', 'password' => $password, 'role' => $role,
                    'branch_id' => in_array($role, ['owner', 'customer', 'content_manager'], true) ? null : $branches[0], 'email_verified_at' => $now,
                ]);
                $accounts[$role]->save();
            }
            foreach ([
                ['Additional driver', 9000, true, null], ['Child seat', 7000, true, $categories['suv']],
                ['Bicycle helmet', 2000, false, $categories['bicycles']], ['Extra luggage rack', 15000, false, $categories['suv']],
            ] as [$name, $price, $perDay, $category]) {
                DB::table('rental_options')->insert(['name' => $name, 'price' => $price, 'per_day' => $perDay, 'category_id' => $category,
                    'created_at' => $now, 'updated_at' => $now]);
            }

            $vehicles = $this->seedFleet($branches, $categories);

            $customer = $accounts['customer'];
            $actor = $accounts['owner'];
            $pricing = app(Pricing::class);
            for ($i = 0; $i < 30; $i++) {
                $vehicle = $vehicles[[0, 1, 2, 3, 4, 5][$i % 6]];
                $start = CarbonImmutable::now()->subDays(180 - $i * 5)->setTime(10, 0);
                $end = $start->addDays(2 + $i % 2);
                $price = $pricing->quote($vehicle, new RentalDates($start, $end), []);
                $booking = Booking::create([
                    'reference' => sprintf('AS-DEMO-%04d', $i + 1), 'user_id' => $customer->id, 'vehicle_id' => $vehicle->id,
                    'branch_id' => $vehicle->branch_id, 'return_branch_id' => $vehicle->branch_id, 'request_key' => Str::uuid(),
                    'request_hash' => hash('sha256', 'demo-'.$i), 'starts_at' => $start, 'ends_at' => $end, 'status' => 'completed',
                    'price_snapshot' => $price, 'terms_snapshot' => ['rental' => config('autosphere.rent_terms')],
                    'phone' => '+212 000 000 000', 'created_at' => $start->subDays(6), 'updated_at' => $end,
                ]);
                foreach (['rental_payment' => $price['total'], 'deposit_collection' => $price['deposit'], 'deposit_release' => $price['deposit']] as $type => $amount) {
                    $time = $type === 'deposit_release' ? $end : $start;
                    DB::table('payments')->insert(['booking_id' => $booking->id, 'user_id' => $actor->id,
                        'request_key' => Str::uuid(), 'type' => $type, 'method' => 'cash', 'amount' => $amount, 'created_at' => $time, 'updated_at' => $time]);
                }
                DB::table('invoices')->insert(['booking_id' => $booking->id, 'reference' => 'INV-'.$booking->reference,
                    'snapshot' => json_encode([...$price, 'late_charge' => 0, 'mileage_charge' => 0, 'balance_at_issue' => 0,
                        'customer' => $customer->name, 'business' => config('autosphere.name'), 'vehicle' => $vehicle->brand.' '.$vehicle->model,
                        'pickup' => $start, 'return' => $end], JSON_THROW_ON_ERROR), 'created_at' => $end]);
                // Sample opinions, marked as synthetic wherever the site shows them.
                $sample = [0 => [4, 'The pickup details were easy to find from the reservation.'], 1 => [5, 'The roof tent was explained at pickup and the tyres were ready for the track.'],
                    4 => [4, 'Small, clean and easy to park. The quote matched what I paid.']][$i] ?? null;
                if ($sample) {
                    DB::table('reviews')->insert(['booking_id' => $booking->id, 'user_id' => $customer->id, 'vehicle_id' => $vehicle->id,
                        'branch_id' => $vehicle->branch_id, 'rating' => $sample[0], 'body' => $sample[1],
                        'status' => 'approved', 'demo' => true, 'created_at' => $end, 'updated_at' => $end]);
                }
            }
            $this->seedOperations($vehicles, $branches, $accounts);
            foreach ([0, 1, 2] as $index) {
                $vehicle = $vehicles[$index];
                $start = CarbonImmutable::now()->addDays($index + 2)->setTime(10, 0);
                $end = $start->addDays(2);
                $booking = Booking::create([
                    'reference' => 'AS-UPCOMING-'.$index, 'user_id' => $customer->id, 'vehicle_id' => $vehicle->id,
                    'branch_id' => $vehicle->branch_id, 'return_branch_id' => $vehicle->branch_id, 'request_key' => Str::uuid(),
                    'request_hash' => hash('sha256', 'upcoming-'.$index), 'starts_at' => $start, 'ends_at' => $end, 'status' => 'confirmed',
                    'price_snapshot' => $pricing->quote($vehicle, new RentalDates($start, $end), []),
                    'terms_snapshot' => ['rental' => config('autosphere.rent_terms')], 'phone' => '+212 000 000 000',
                ]);
                DB::table('allocations')->insert(['vehicle_id' => $vehicle->id, 'booking_id' => $booking->id, 'kind' => 'rental',
                    'starts_at' => $start, 'ends_at' => $end->addHour(), 'created_at' => $now, 'updated_at' => $now]);
                DB::table('audit_events')->insert(['action' => 'booking.confirmed', 'user_id' => $actor->id, 'branch_id' => $vehicle->branch_id,
                    'subject' => 'booking', 'subject_id' => $booking->id, 'created_at' => $now->copy()->subHours($index + 1)]);
                DB::table('sales')->insert(['vehicle_id' => $vehicle->id, 'user_id' => $customer->id, 'branch_id' => $vehicle->branch_id,
                    'reference' => 'SALE-DEMO-'.$index, 'kind' => ['inquiry', 'test_drive', 'quotation'][$index], 'status' => ['new', 'contacted', 'negotiation'][$index],
                    'message' => 'Synthetic demonstration inquiry.', 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('allocations')->insert(['vehicle_id' => $vehicles[4]->id, 'kind' => 'maintenance', 'label' => 'Scheduled service',
                'starts_at' => $now->copy()->addDay(), 'ends_at' => $now->copy()->addDays(2), 'created_at' => $now, 'updated_at' => $now]);
            $serviced = $vehicles[3];
            DB::table('maintenance_work_orders')->insert([
                'vehicle_id' => $serviced->id, 'branch_id' => $serviced->branch_id, 'created_by' => $actor->id, 'released_by' => $actor->id,
                'status' => 'completed', 'kind' => 'oil', 'title' => 'Demo oil and filter service', 'provider' => 'Demo workshop',
                'planned_start' => $now->copy()->subMonths(3), 'planned_end' => $now->copy()->subMonths(3)->addHour(),
                'started_at' => $now->copy()->subMonths(3), 'closed_at' => $now->copy()->subMonths(3)->addHour(),
                'parts_cost' => 28000, 'labor_cost' => 12000, 'currency' => config('autosphere.currency'),
                'completed_mileage' => $serviced->mileage - 3000, 'next_service_mileage' => $serviced->mileage + 500,
                'next_service_on' => $now->copy()->setTimezone(config('autosphere.timezone'))->toDateString(),
                'closure_notes' => 'Synthetic service record with completed inspection.', 'created_at' => $now, 'updated_at' => $now,
            ]);
            app(MaintenanceReminders::class)->send();
            DB::table('support_tickets')->insert(['user_id' => $customer->id, 'subject' => 'Pickup information',
                'message' => 'Synthetic request for pickup directions.', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('site_content')->insert([
                ['key' => 'homepage', 'published' => json_encode([
                    'title' => 'The road is yours.', 'subtitle' => 'Rent for the weekend or find your next car. Explore a carefully selected fleet across Morocco.',
                    'collection_heading' => 'Find your next drive.', 'story_heading' => 'Pick up closer to your plans.',
                    'story_body' => 'Start from a city that works for you. Browse each branch to see its fleet and pickup details.',
                ], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now],
                ['key' => 'demo_initialized', 'published' => '{}', 'created_at' => $now, 'updated_at' => $now],
            ]);
        });
    }

    /** Fifty-four vehicles: every model of the fleet file, spread over the three branches. */
    private function seedFleet(array $branches, array $categories): array
    {
        $models = require __DIR__.'/data/fleet.php';
        $vehicles = [];
        for ($i = 0; $i < 54; $i++) {
            $spec = $models[$i % count($models)];
            $copy = intdiv($i, count($models));
            $year = $spec['year'] + $copy;
            $new = $copy > 0 && $year >= 2024;
            $reference = sprintf('AS-V%03d', $i + 1);
            $saleOnly = $i % 9 === 8 && $i !== 53;
            $vehicles[] = Vehicle::create([
                'branch_id' => $branches[$i % 3], 'category_id' => $categories[$spec['category']], 'reference' => $reference,
                'slug' => Str::slug($spec['brand'].' '.$spec['model'].' '.$reference), 'brand' => $spec['brand'], 'model' => $spec['model'],
                'year' => $year, 'condition' => $new ? 'new' : 'used',
                'transmission' => $spec['transmission'], 'fuel' => $spec['fuel'], 'seats' => $spec['seats'],
                'mileage' => $spec['mileage'] === 0 ? 0 : ($new ? 15 : $spec['mileage'] + $copy * 4150),
                'daily_rate' => $saleOnly ? null : $spec['rate'], 'weekly_rate' => $spec['rate'] * 6, 'monthly_rate' => $spec['rate'] * 23,
                'hourly_rate' => $spec['category'] === 'bicycles' && !$saleOnly ? 2000 : null,
                'sale_price' => $i % 7 === 6 ? null : $spec['sale'], 'deposit' => $spec['rate'] * 2, 'buffer_minutes' => $i < 3 ? 60 : 0,
                'status' => 'available', 'published' => true, 'featured' => in_array($i, [0, 1, 2, 5, 12, 14], true),
                'image' => '/images/fleet/'.$spec['photo'].'.webp', 'description' => $spec['description'],
            ]);
        }

        return $vehicles;
    }

    /**
     * A working week at the three branches, so the dashboards have something to show: cars out on
     * the road, handovers over the next days, requests waiting, two cars in the workshop, past
     * rentals, two closed sales and the costs of the last months. All of it is synthetic.
     */
    private function seedOperations(array $vehicles, array $branches, array $accounts): void
    {
        $now = CarbonImmutable::now();
        $actor = $accounts['owner'];
        $customers = [];
        foreach (['Salma Idrissi', 'Youssef Amrani', 'Hajar Bennis', 'Omar Tazi', 'Nora Alaoui', 'Karim Fassi'] as $name) {
            $person = (new User)->forceFill(['name' => $name.' (demo)', 'email' => Str::slug($name, '.').'@autosphere.test',
                'password' => Str::random(40), 'role' => 'customer', 'branch_id' => null, 'email_verified_at' => $now]);
            $person->save();
            $customers[] = $person;
        }
        $number = 0;
        $reserve = function (int $index, CarbonImmutable $start, CarbonImmutable $end, string $status, ?int $return = null) use ($vehicles, $customers, $now, &$number) {
            $vehicle = $vehicles[$index];
            $customer = $customers[$number % count($customers)];
            $price = app(Pricing::class)->quote($vehicle, new RentalDates($start, $end), []);

            ++$number;

            return [Booking::create([
                'reference' => sprintf('AS-WEEK-%03d', $number), 'user_id' => $customer->id, 'vehicle_id' => $vehicle->id,
                'branch_id' => $vehicle->branch_id, 'return_branch_id' => $return ?? $vehicle->branch_id, 'request_key' => Str::uuid(),
                'request_hash' => hash('sha256', 'week-'.$number), 'starts_at' => $start, 'ends_at' => $end, 'status' => $status,
                'price_snapshot' => $price, 'terms_snapshot' => ['rental' => config('autosphere.rent_terms')],
                'phone' => '+212 000 000 000', 'created_at' => $start->subDays(4)->min($now), 'updated_at' => $now,
            ]), $price];
        };
        $allocate = fn (Booking $booking, string $kind, ?CarbonImmutable $expires = null) => DB::table('allocations')->insert([
            'vehicle_id' => $booking->vehicle_id, 'booking_id' => $booking->id, 'kind' => $kind, 'starts_at' => $booking->starts_at,
            'ends_at' => $booking->ends_at, 'expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pay = fn (Booking $booking, string $type, int $amount, CarbonImmutable $time) => DB::table('payments')->insert([
            'booking_id' => $booking->id, 'user_id' => $actor->id, 'request_key' => Str::uuid(), 'type' => $type,
            'method' => $booking->id % 3 ? 'cash' : 'bank_transfer',
            'amount' => $amount, 'created_at' => $time, 'updated_at' => $time,
        ]);

        // out on the road now: [vehicle, days since pickup, days until return]
        foreach ([[20, 2, 1], [23, 5, 2], [24, 1, 1], [25, 3, 3], [29, 4, 6], [30, 1, 2], [32, 2, 4], [34, 1, 3], [36, 1, 1], [46, 6, 5], [43, 3, 0]] as [$index, $since, $left]) {
            $start = $now->subDays($since)->setTime(9 + $index % 6, 0);
            $end = $left === 0 ? $now->subHours(3) : $now->addDays($left)->setTime(10 + $index % 8, 0);
            [$booking, $price] = $reserve($index, $start, $end, 'active_rental', $index % 4 === 1 ? $branches[($index + 1) % 3] : null);
            $allocate($booking, 'rental');
            $vehicles[$index]->update(['status' => 'rented']);
            $pay($booking, 'rental_payment', $price['total'], $start);
            $pay($booking, 'deposit_collection', $price['deposit'], $start);
        }
        // confirmed for the next days: [vehicle, days until pickup, length]. The Porsche in
        // Marrakech stays free, so that a one-way rental can always be tried.
        foreach ([[21, 1, 3], [22, 1, 2], [31, 2, 2], [33, 2, 5], [37, 3, 2], [39, 3, 1], [19, 4, 3], [41, 4, 6], [42, 5, 2], [45, 5, 4], [47, 6, 1], [50, 6, 2], [52, 6, 7]] as [$index, $until, $length]) {
            $start = $now->addDays($until)->setTime(9 + $index % 9, 0);
            [$booking] = $reserve($index, $start, $start->addDays($length), $until === 1 ? 'ready_for_pickup' : 'confirmed', $index % 5 === 1 ? $branches[($index + 2) % 3] : null);
            $allocate($booking, 'rental');
        }
        // requests waiting for a branch to answer
        foreach ([[38, 8, 3], [49, 9, 4], [10, 7, 2]] as [$index, $until, $length]) {
            $start = $now->addDays($until)->setTime(11, 0);
            [$booking] = $reserve($index, $start, $start->addDays($length), 'pending_confirmation');
            $allocate($booking, 'hold', $now->addDays(5));
        }
        // finished rentals of the last six months
        for ($i = 0; $i < 66; $i++) {
            $index = [9, 11, 12, 13, 14, 15, 16, 18, 19, 21, 22, 33, 37, 39, 40, 41, 42, 45, 50, 52][($i * 7) % 20];
            $start = $now->subDays((int) round(176 * (1 - ($i / 66) ** .82)) + 6)->setTime(9 + $i % 8, 0);
            $end = $start->addDays(1 + $i % 4);
            [$booking, $price] = $reserve($index, $start, $end, 'completed');
            $pay($booking, 'rental_payment', $price['total'], $start);
            $pay($booking, 'deposit_collection', $price['deposit'], $start);
            $pay($booking, 'deposit_release', $price['deposit'], $end);
        }
        // two cars in the workshop
        foreach ([[28, 'repair', 'Front brake discs and pads', 5], [51, 'inspection', 'First service', 2]] as [$index, $kind, $title, $days]) {
            $vehicle = $vehicles[$index];
            $allocation = DB::table('allocations')->insertGetId(['vehicle_id' => $vehicle->id, 'kind' => 'maintenance', 'label' => $title,
                'starts_at' => $now->subDay(), 'ends_at' => $now->addDays($days), 'created_at' => $now, 'updated_at' => $now]);
            DB::table('maintenance_work_orders')->insert(['vehicle_id' => $vehicle->id, 'branch_id' => $vehicle->branch_id, 'allocation_id' => $allocation,
                'created_by' => $actor->id, 'status' => 'in_progress', 'kind' => $kind, 'title' => $title, 'provider' => 'Demo workshop',
                'planned_start' => $now->subDay(), 'planned_end' => $now->addDays($days), 'started_at' => $now->subDay(),
                'currency' => config('autosphere.currency'), 'created_at' => $now, 'updated_at' => $now]);
            $vehicle->update(['status' => 'maintenance']);
        }
        // two cars sold
        foreach ([[35, 74, 14200000], [44, 22, 19100000]] as $n => [$index, $days, $price]) {
            $vehicle = $vehicles[$index];
            $customer = $customers[$n];
            $time = $now->subDays($days);
            $sale = DB::table('sales')->insertGetId(['vehicle_id' => $vehicle->id, 'user_id' => $customer->id, 'branch_id' => $vehicle->branch_id,
                'reference' => 'SALE-CLOSED-'.($n + 1), 'kind' => 'offer', 'status' => 'delivered', 'message' => 'Synthetic closed sale.',
                'agreed_price' => $price, 'agreed_currency' => config('autosphere.currency'), 'sold_at' => $time, 'delivered_at' => $time->addDays(2),
                'created_at' => $time->subDays(12), 'updated_at' => $time]);
            foreach ([['deposit', (int) ($price * .1)], ['balance', (int) ($price * .9)]] as $step => [$type, $amount]) {
                DB::table('sale_payments')->insert(['sale_id' => $sale, 'actor_id' => $actor->id, 'request_key' => Str::uuid(),
                    'reference' => 'SAL-DEMO-'.$n.$step, 'type' => $type, 'method' => 'bank_transfer', 'amount' => $amount, 'currency' => config('autosphere.currency'),
                    'snapshot' => json_encode(['business' => config('autosphere.name'), 'customer' => $customer->name,
                        'vehicle' => $vehicle->brand.' '.$vehicle->model, 'sale' => 'SALE-CLOSED-'.($n + 1), 'agreed_price' => $price,
                        'net' => $step ? $price : $amount, 'due' => $step ? 0 : $price - $amount], JSON_THROW_ON_ERROR),
                    'created_at' => $time, 'updated_at' => $time]);
            }
            $vehicle->update(['status' => 'sold', 'published' => false]);
        }
        // what the branches spent
        foreach ([['rent', 'Branch rent', 1450000], ['insurance', 'Fleet insurance', 980000], ['cleaning', 'Washing and valeting', 240000], ['maintenance', 'Tyres and consumables', 520000]] as $c => [$category, $description, $amount]) {
            for ($month = 0; $month < 6; $month++) {
                $spent = $now->subMonthsNoOverflow($month)->startOfMonth()->addDays(2 + $c)->min($now);
                DB::table('expenses')->insert(['branch_id' => $branches[($month + $c) % 3], 'user_id' => $actor->id, 'request_key' => Str::uuid(),
                    'category' => $category, 'supplier' => 'Demo supplier', 'description' => $description, 'amount' => $amount + ($month * 7919 % 13) * 5000,
                    'currency' => config('autosphere.currency'), 'spent_on' => $spent->toDateString(), 'status' => 'approved',
                    'approved_by' => $actor->id, 'approved_at' => $spent, 'created_at' => $spent, 'updated_at' => $spent]);
            }
        }
        foreach ([['booking.active_rental', 20, 5], ['booking.confirmed', 21, 9], ['vehicle.updated', 28, 20], ['booking.returned', 12, 27], ['sale.delivered', 44, 31]] as [$action, $index, $hours]) {
            DB::table('audit_events')->insert(['action' => $action, 'user_id' => $actor->id, 'branch_id' => $vehicles[$index]->branch_id,
                'subject' => Str::before($action, '.'), 'subject_id' => $vehicles[$index]->id, 'created_at' => $now->subHours($hours)]);
        }
    }

    private function seedEditorial($now): void
    {
        foreach ([
            ['guide', 'planning-an-atlas-drive', 'en', 'Planning a drive through the Atlas', 'What to check before you reserve a vehicle for a mountain route.',
                "Use your route and luggage needs to narrow down the fleet before selecting dates. Confirm your pickup and return branch with the reservation.\n\nBefore your handover, review the included distance, fuel or battery status, and upcoming road conditions.",
                '/images/atlas.webp'],
            ['guide', 'planning-an-atlas-drive', 'fr', 'Préparer un trajet dans l’Atlas', 'Les points à vérifier avant de réserver votre véhicule.',
                "Choisissez un véhicule adapté à votre trajet et à vos bagages. Vérifiez l’agence et les horaires de prise en charge dans votre réservation.\n\nAvant le départ, vérifiez le kilométrage inclus et le niveau de carburant ou de batterie.",
                '/images/atlas.webp'],
            ['page', 'about', 'en', 'About AutoSphere', 'Vehicle rental and sales across Morocco.',
                'AutoSphere lets you browse the fleet, request a rental, and talk to a branch about purchasing a vehicle. This demonstration uses fictional agencies and illustrative photography.', null],
        ] as [$kind, $slug, $locale, $title, $summary, $body, $cover]) {
            $entry = json_encode(compact('title', 'summary', 'body', 'cover'), JSON_THROW_ON_ERROR);
            DB::table('website_entries')->insertOrIgnore(compact('kind', 'slug', 'locale') + [
                'draft' => $entry, 'published' => $entry, 'published_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
};
