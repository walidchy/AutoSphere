<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalDates;
use App\Services\CardGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $owner;

    private User $otherBranchAgent;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-02-08 09:20:00 UTC'));
        $branch = DB::table('branches')->insertGetId(['name' => 'Main', 'city' => 'Casablanca', 'address' => 'Test address']);
        $other = DB::table('branches')->insertGetId(['name' => 'Other', 'city' => 'Tangier', 'address' => 'Test address']);
        $category = DB::table('categories')->insertGetId(['name' => 'Compact', 'slug' => 'compact']);
        $this->customer = User::factory()->create();
        $this->owner = User::factory()->create(['role' => 'owner']);
        $this->otherBranchAgent = User::factory()->create(['role' => 'rental_agent', 'branch_id' => $other]);
        $this->vehicle = Vehicle::create([
            'branch_id' => $branch, 'category_id' => $category, 'reference' => 'TEST-V1', 'slug' => 'test-vehicle',
            'brand' => 'Dacia', 'model' => 'Sandero', 'year' => 2024, 'daily_rate' => 35000, 'weekly_rate' => 190000,
            'monthly_rate' => 690000, 'deposit' => 50000, 'mileage' => 500, 'published' => true, 'sale_price' => 9000000,
        ]);
    }

    public function test_customer_request_commits_an_idempotent_hold_and_guards_access(): void
    {
        $input = $this->rental();
        $this->postJson('/api/v1/customer/bookings', $input)->assertUnauthorized();
        $this->actingAs($this->customer);
        $first = $this->postJson('/api/v1/customer/bookings', $input)->assertCreated()->assertJsonPath('status', 'pending_confirmation');
        $id = $first->json('id');
        $this->postJson('/api/v1/customer/bookings', $input)->assertOk()->assertJsonPath('id', $id);
        $this->postJson('/api/v1/customer/bookings', [...$input, 'phone' => '+212 000 111 111'])->assertConflict();
        $this->postJson('/api/v1/customer/bookings', [...$input, 'request_key' => Str::uuid()->toString()])->assertConflict();
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('allocations', 1);

        $this->actingAs(User::factory()->create())->getJson('/api/v1/customer/bookings/'.$id)->assertNotFound();
        $this->actingAs($this->otherBranchAgent)->getJson('/api/v1/staff/bookings/'.$id)->assertForbidden();
        $this->getJson('/api/v1/staff/bookings')->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($this->customer)->postJson('/api/v1/staff/bookings/'.$id.'/transition', ['status' => 'confirmed'])->assertForbidden();
    }

    public function test_operations_dashboard_filters_scheduled_events_by_branch_category_and_business_date(): void
    {
        // An hour ahead of UTC all year. Casablanca itself has stayed on UTC since 20 September 2026.
        config(['autosphere.timezone' => 'Africa/Lagos']);
        $booking = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $endpoint = '/api/v1/staff/dashboard';
        $this->getJson($endpoint)->assertForbidden();
        $this->actingAs($this->owner)->postJson('/api/v1/staff/bookings/'.$booking.'/transition', ['status' => 'confirmed'])->assertOk();
        $this->getJson($endpoint)->assertOk()->assertJsonPath('metrics.pickups', 1)->assertJsonPath('metrics.returns', 1);

        $destination = $this->otherBranchAgent->branch_id;
        Booking::findOrFail($booking)->update(['starts_at' => CarbonImmutable::parse('2027-05-09 23:30 UTC'),
            'ends_at' => CarbonImmutable::parse('2027-05-10 23:00 UTC'), 'return_branch_id' => $destination]);
        $dates = '?from=2027-05-10&to=2027-05-10';
        $this->getJson($endpoint.$dates.'&category='.$this->vehicle->category_id.'&branch='.$this->vehicle->branch_id)
            ->assertOk()->assertJsonPath('metrics.fleet', 1)->assertJsonPath('metrics.pickups', 1)->assertJsonPath('metrics.returns', 0)
            ->assertJsonCount(0, 'activity');
        $otherCategory = DB::table('categories')->insertGetId(['name' => 'Utility', 'slug' => 'utility']);
        $this->getJson($endpoint.$dates.'&category='.$otherCategory)->assertOk()
            ->assertJsonPath('metrics.fleet', 0)->assertJsonPath('metrics.pickups', 0);
        $this->getJson($endpoint.'?from=2027-05-11&to=2027-05-10')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson($endpoint.'?from=2027-05-10')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($this->otherBranchAgent)->getJson($endpoint.'?branch='.$this->vehicle->branch_id)->assertForbidden();
        $this->getJson($endpoint.'?from=2027-05-11&to=2027-05-11')->assertOk()
            ->assertJsonPath('metrics.fleet', 0)->assertJsonPath('metrics.pickups', 0)->assertJsonPath('metrics.returns', 1);
    }

    public function test_operations_dashboard_reports_each_day_each_branch_and_the_next_handovers(): void
    {
        config(['autosphere.timezone' => 'Africa/Lagos']);
        $endpoint = '/api/v1/staff/dashboard';
        $booking = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $this->actingAs($this->owner)->getJson($endpoint)->assertOk()->assertJsonCount(0, 'handovers');
        $this->postJson('/api/v1/staff/bookings/'.$booking.'/transition', ['status' => 'confirmed'])->assertOk();

        $report = $this->getJson($endpoint)->assertOk()->json();
        $this->assertSame(1, array_sum(array_column($report['schedule'], 'pickups')));
        $this->assertSame($report['metrics']['returns'], array_sum(array_column($report['schedule'], 'returns')));
        $this->assertContains(count($report['schedule']), [7, 8]);
        $branch = collect($report['branches'])->firstWhere('id', $this->vehicle->branch_id);
        $this->assertSame([1, 1, 0], [$branch['fleet'], $branch['available'], $branch['rented']]);
        $this->assertSame($report['metrics']['fleet'], array_sum(array_column($report['categories'], 'fleet')));
        $this->assertSame(['pickup', $booking, $this->vehicle->branch_id],
            [$report['handovers'][0]['kind'], $report['handovers'][0]['booking'], $report['handovers'][0]['branch_id']]);

        // the day follows the business clock, and quiet days are listed with zeros
        Booking::findOrFail($booking)->update(['starts_at' => CarbonImmutable::parse('2027-05-09 23:30 UTC'), 'ends_at' => CarbonImmutable::parse('2027-05-12 09:00 UTC')]);
        $this->getJson($endpoint.'?from=2027-05-09&to=2027-05-12')->assertOk()->assertJsonCount(4, 'schedule')
            ->assertJsonPath('schedule.0', ['date' => '2027-05-09', 'pickups' => 0, 'returns' => 0])
            ->assertJsonPath('schedule.1', ['date' => '2027-05-10', 'pickups' => 1, 'returns' => 0])
            ->assertJsonPath('schedule.3.returns', 1);
        $this->getJson($endpoint.'?from=2027-01-01&to=2027-12-31')->assertOk()->assertJsonCount(0, 'schedule')->assertJsonPath('metrics.pickups', 1);

        // staff who cannot open reservations do not see them here either
        $editor = User::factory()->create(['role' => 'content_manager', 'branch_id' => $this->vehicle->branch_id]);
        $this->actingAs($editor)->getJson($endpoint)->assertOk()->assertJsonCount(0, 'handovers');
    }

    public function test_prices_use_weekly_pack_and_category_options(): void
    {
        $option = DB::table('rental_options')->insertGetId(['name' => 'Driver', 'price' => 5000, 'per_day' => true, 'active' => true]);
        $quote = $this->rental('+1 day', '+9 days', ['options' => [$option]]);
        $this->postJson('/api/v1/catalog/quote', $quote)->assertOk()
            ->assertJsonPath('days', 8)->assertJsonPath('base', 225000)->assertJsonPath('total', 265000)->assertJsonPath('deposit', 50000);
        $this->postJson('/api/v1/catalog/quote', [...$quote, 'options' => [9999]])->assertUnprocessable();
        $this->postJson('/api/v1/catalog/quote', [...$quote, 'starts_at' => '2027-02-31T10:00'])->assertUnprocessable();
    }

    public function test_class_booking_requires_an_enabled_category_and_commits_an_actual_vehicle(): void
    {
        $category = $this->vehicle->category_id;
        $request = [...$this->rental(), 'class_category_id' => $category];
        $quote = '/api/v1/catalog/quote';
        $this->postJson($quote, $request)->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        unset($request['vehicle_id']);
        $this->postJson($quote, $request)->assertUnprocessable();
        $this->actingAs($this->owner)->postJson('/api/v1/staff/categories/'.$category, [
            'name' => 'Compact', 'class_reservations' => true,
        ])->assertOk();
        $this->postJson($quote, $request)->assertOk()->assertJsonPath('total', 35000);
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $request)->assertCreated()
            ->assertJsonPath('requested_category_id', $category)->assertJsonPath('vehicle.id', $this->vehicle->id);
        $this->postJson('/api/v1/customer/bookings', $request)->assertOk();
        $this->postJson($quote, $request)->assertConflict();
        $this->actingAs(User::factory()->create())->postJson('/api/v1/customer/bookings', [
            ...$request, 'request_key' => Str::uuid()->toString(),
        ])->assertConflict();
        $this->assertDatabaseCount('allocations', 1);
    }

    public function test_staff_search_checks_role_and_branch_for_matching_records(): void
    {
        $origin = $this->vehicle->branch_id;
        $destination = $this->otherBranchAgent->branch_id;
        $manager = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $origin]);
        $staff = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $origin, 'name' => 'Searchable employee']);
        $this->vehicle->update(['reference' => 'Searchable-Vehicle']);
        $this->customer->update(['name' => 'Searchable Customer']);
        $booking = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        DB::table('bookings')->where('id', $booking)->update(['reference' => 'Searchable-Rental']);
        DB::table('payments')->insert([
            'booking_id' => $booking, 'user_id' => $manager->id, 'request_key' => Str::uuid()->toString(),
            'type' => 'rental_payment', 'method' => 'card', 'amount' => 35000, 'provider_reference' => 'Searchable-Payment',
        ]);
        DB::table('invoices')->insert([
            'booking_id' => $booking, 'reference' => 'Searchable-Invoice', 'snapshot' => '{}', 'created_at' => now(),
        ]);
        DB::table('documents')->insert([
            'booking_id' => $booking, 'uploaded_by' => $manager->id, 'kind' => 'contract', 'title' => 'Searchable Contract',
            'storage_key' => 'demo-fixture', 'mime' => 'application/pdf', 'bytes' => 100,
        ]);
        DB::table('support_tickets')->insert([
            'user_id' => $this->customer->id, 'branch_id' => $destination, 'subject' => 'Searchable Ticket', 'message' => 'Synthetic fixture',
        ]);
        $url = '/api/v1/staff/search?q=Searchable';
        $this->getJson($url)->assertForbidden();
        $this->actingAs($this->otherBranchAgent)->getJson($url)->assertExactJson([]);
        $fleet = $this->actingAs($staff)->getJson($url)->assertOk()->json();
        $this->assertSame(['vehicles'], array_column($fleet, 'kind'));
        $groups = $this->actingAs($manager)->getJson($url)->assertOk()->json();
        $this->assertSame(['vehicles', 'reservations', 'invoices', 'payments', 'contracts', 'customers'], array_column($groups, 'kind'));
        $this->assertSame('/staff/bookings/'.$booking, $groups[1]['items'][0]['path']);
        $this->assertSame('/staff/customers?customer='.$this->customer->id, $groups[5]['items'][0]['path']);
        $this->actingAs($this->otherBranchAgent)->getJson('/api/v1/staff/customers?customer='.$this->customer->id)->assertJsonPath('total', 0);
        $all = $this->actingAs($this->owner)->getJson($url)->assertOk()->json();
        $this->assertContains('support', array_column($all, 'kind'));
        $this->assertContains('employees', array_column($all, 'kind'));
        $this->getJson('/api/v1/staff/search?q=%25%25')->assertExactJson([]);
        $this->getJson('/api/v1/staff/search?q=x')->assertUnprocessable();

        $inventory = '/api/v1/staff/vehicles?q=Searchable';
        $this->actingAs($this->customer)->getJson($inventory)->assertForbidden();
        $this->actingAs($manager)->getJson($inventory)->assertOk()
            ->assertJsonPath('data.0.reference', 'Searchable-Vehicle')->assertJsonPath('total', 1);
        $this->getJson($inventory.'&branch='.$destination)->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($this->owner)->getJson($inventory.'&branch='.$origin)->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/staff/vehicles?q=%25%25')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_branch_transfer_blocks_incompatible_rentals_and_requires_destination_check_in(): void
    {
        $origin = $this->vehicle->branch_id;
        $destination = $this->otherBranchAgent->branch_id;
        $originManager = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $origin]);
        $destinationManager = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $destination]);
        $third = DB::table('branches')->insertGetId(['name' => 'Third', 'city' => 'Rabat', 'address' => 'Test address']);
        $unrelated = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $third]);
        $future = $this->rental('+5 days', '+6 days');
        $window = $this->rental('+2 days', '+3 days');
        $plan = ['vehicle_id' => $this->vehicle->id, 'destination_id' => $destination,
            'starts_at' => $window['starts_at'], 'ends_at' => $window['ends_at'], 'cost' => 25000];
        $root = '/api/v1/staff/transfers';

        $hold = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $future)->assertCreated()->json('id');
        $this->actingAs($originManager)->postJson($root, $plan)->assertConflict();
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings/'.$hold.'/transition', ['status' => 'cancelled', 'reason' => 'Change of plans'])->assertOk();
        $this->actingAs($destinationManager)->postJson($root, $plan)->assertForbidden();
        $transfer = $this->actingAs($originManager)->postJson($root, $plan)->assertCreated()
            ->assertJsonPath('responsible_id', $originManager->id)
            ->assertJsonPath('cost', 25000)->json('id');
        $path = $root.'/'.$transfer.'/transition';
        $this->postJson($root, $plan)->assertConflict();
        $this->getJson('/api/v1/staff/calendar')->assertJsonPath('data.0.kind', 'transfer');
        $this->getJson($root.'/vehicles?q=TEST-V1')->assertExactJson([]);
        $this->postJson('/api/v1/catalog/quote', $this->rental('+1 hour', '+1 day'))->assertOk();
        $this->postJson('/api/v1/catalog/quote', $future)->assertConflict();
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', [...$future, 'request_key' => Str::uuid()->toString()])->assertConflict();
        $this->actingAs($unrelated)->getJson($root)->assertJsonPath('total', 0);
        $this->actingAs($destinationManager)->getJson($root)->assertJsonPath('data.0.id', $transfer);
        $this->postJson($path, ['status' => 'in_transit'])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/api/v1/staff/branches/'.$destination, [
            'name' => 'Other', 'city' => 'Tangier', 'address' => 'Test address', 'active' => false,
        ])->assertConflict();
        $before = $this->rental('+1 hour', '+25 hours');
        $beforeId = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $before)->assertCreated()->json('id');
        $this->actingAs($originManager)->postJson($path, ['status' => 'in_transit'])->assertConflict();
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings/'.$beforeId.'/transition', ['status' => 'cancelled', 'reason' => 'Change of plans'])->assertOk();
        $this->actingAs($originManager)->postJson($path, ['status' => 'in_transit'])->assertOk()
            ->assertJsonPath('status', 'in_transit')->assertJsonStructure(['departed_at']);
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'branch_id' => $origin, 'status' => 'in_transit']);
        $this->postJson($path, ['status' => 'cancelled'])->assertConflict();
        $this->postJson($path, ['status' => 'arrived', 'condition' => 'No damage'])->assertForbidden();
        $this->actingAs($destinationManager)->postJson($path, ['status' => 'arrived'])->assertUnprocessable();
        $this->postJson($path, ['status' => 'arrived', 'condition' => 'No damage'])->assertOk()
            ->assertJsonPath('condition', 'No damage')->assertJsonStructure(['arrived_at']);
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'branch_id' => $destination, 'status' => 'cleaning']);
        $this->assertDatabaseMissing('allocations', ['vehicle_id' => $this->vehicle->id, 'kind' => 'transfer']);
        $this->postJson('/api/v1/catalog/quote', [...$future, 'branch_id' => $destination, 'return_branch_id' => $destination])->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'transfer.arrived', 'branch_id' => $destination]);
    }

    public function test_optional_hourly_pricing_uses_whole_hours_and_daily_packs(): void
    {
        $this->vehicle->update(['hourly_rate' => 5000]);
        $input = $this->rental('+1 day', '+2 days');
        $pickup = RentalDates::parse($input['starts_at'], 'starts_at')->setTimezone(config('autosphere.timezone'));
        $short = [...$input, 'ends_at' => $pickup->addMinutes(75)->format('Y-m-d\TH:i')];
        $this->postJson('/api/v1/catalog/quote', $short)->assertOk()->assertJsonPath('hours', 2)->assertJsonPath('total', 10000);
        $mixed = [...$input, 'ends_at' => $pickup->addHours(25)->format('Y-m-d\TH:i')];
        $this->postJson('/api/v1/catalog/quote', $mixed)->assertOk()->assertJsonPath('hours', 25)
            ->assertJsonPath('total', 40000);
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', [...$short, 'expected_total' => 10000])
            ->assertCreated()->assertJsonPath('price_snapshot.hours', 2);
    }

    public function test_branch_hours_and_holidays_are_enforced_by_search_and_booking(): void
    {
        $origin = $this->vehicle->branch_id;
        $destination = $this->otherBranchAgent->branch_id;
        $hours = array_fill_keys(Branch::DAYS, ['opens' => '08:00', 'closes' => '17:00']);
        $hours['sunday'] = null;
        $agency = [
            'name' => 'Main', 'city' => 'Casablanca', 'address' => 'Test address', 'active' => true,
            'phone' => '+212 520 000 000', 'email' => 'branch@example.test', 'pickup_instructions' => 'Counter by the entrance.',
            'opening_hours' => $hours, 'closed_dates' => [],
        ];
        $path = '/api/v1/staff/branches/';
        $invalid = [...$hours, 'monday' => ['opens' => '17:00', 'closes' => '08:00']];
        $this->actingAs($this->customer)->postJson($path.$origin, $agency)->assertForbidden();
        $this->actingAs($this->owner)->postJson($path.$origin, [...$agency, 'opening_hours' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('opening_hours.monday.closes');
        $this->postJson($path.$origin, $agency)->assertOk()->assertJsonPath('opening_hours.sunday', null);
        $this->postJson($path.$destination, [...$agency, 'name' => 'Other', 'city' => 'Tangier', 'closed_dates' => ['2027-02-10']])->assertOk();
        $this->getJson('/api/v1/catalog/meta')->assertJsonPath('branches.0.pickup_instructions', 'Counter by the entrance.');

        $closedPickup = $this->rental('+1 day', '+2 days', ['starts_at' => '2027-02-09T17:00']);
        $this->postJson('/api/v1/catalog/quote', $closedPickup, ['Accept-Language' => 'fr'])
            ->assertUnprocessable()->assertJsonPath('errors.starts_at.0', 'Choisissez une heure de départ pendant les horaires de cette agence.');
        $this->getJson('/api/v1/catalog?'.http_build_query([
            'branch' => $origin, 'starts_at' => $closedPickup['starts_at'], 'ends_at' => $closedPickup['ends_at'],
        ]))->assertOk()->assertJsonPath('total', 0);

        $holiday = $this->rental('+1 day', '+2 days', ['return_branch_id' => $destination]);
        $this->postJson('/api/v1/catalog/quote', $holiday)->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->getJson('/api/v1/catalog?'.http_build_query([
            'return_branch' => $destination, 'starts_at' => $holiday['starts_at'], 'ends_at' => $holiday['ends_at'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $holiday)->assertUnprocessable()->assertJsonValidationErrors('ends_at');

        $regular = $this->rental('+3 days', '+4 days', ['return_branch_id' => $destination]);
        $id = $this->postJson('/api/v1/customer/bookings', $regular)->assertCreated()->json('id');
        $this->actingAs($this->owner)->postJson($path.$destination, [...$agency, 'closed_dates' => ['2027-02-12']])->assertConflict();
        $this->postJson('/api/v1/staff/bookings/'.$id.'/transition', ['status' => 'confirmed'])->assertOk();
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings/'.$id.'/changes/quote', [
            'starts_at' => $regular['starts_at'], 'ends_at' => '2027-02-12T18:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    }

    public function test_staff_can_complete_handover_return_and_invoice_with_separate_deposit(): void
    {
        $id = $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $this->actingAs($this->owner);
        $this->action($id, 'active_rental', $this->inspection(500))->assertConflict();
        $this->action($id, 'confirmed')->assertOk();
        $this->action($id, 'ready_for_pickup')->assertOk();
        $this->action($id, 'active_rental', $this->inspection(500))->assertUnprocessable();

        $pay = ['request_key' => Str::uuid()->toString(), 'type' => 'rental_payment', 'amount' => 35000, 'method' => 'cash'];
        $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', $pay)->assertOk();
        $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', $pay)->assertOk();
        $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', [...$pay, 'amount' => 10000])->assertConflict();
        $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', [...$pay, 'request_key' => Str::uuid()->toString(), 'type' => 'deposit_collection', 'amount' => 50000])->assertOk();
        $this->assertDatabaseCount('payments', 2);

        $this->action($id, 'active_rental', $this->inspection(500))->assertOk()->assertJsonPath('status', 'active_rental');
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'status' => 'rented']);
        $this->travel(1)->days();
        $this->travel(45)->minutes();
        $this->action($id, 'returned', $this->inspection(800))->assertOk();
        $this->action($id, 'under_inspection')->assertOk();
        $this->action($id, 'completed', ['vehicle_status' => 'available'])->assertOk();
        $invoice = DB::table('invoices')->where('booking_id', $id)->first();
        $snapshot = json_decode($invoice->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(50000, $snapshot['total']); // 35000 rental + 10000 mileage + 5000 late.
        $this->assertSame(15000, $snapshot['balance_at_issue']);

        $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', [...$pay, 'request_key' => Str::uuid()->toString(),
            'type' => 'deposit_release', 'amount' => 50000, 'reason' => 'Inspection passed'])->assertOk();
        $this->getJson('/api/v1/staff/finance')->assertOk()->assertJsonPath('rental_net', 35000)->assertJsonPath('held_deposits', 0);
        $this->actingAs($this->customer)->get('/api/v1/customer/bookings/'.$id.'/invoice')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->create())->getJson('/api/v1/customer/bookings/'.$id.'/invoice')->assertNotFound();
    }

    public function test_maintenance_adjacent_rentals_and_expired_holds(): void
    {
        $this->actingAs($this->owner);
        $input = $this->rental('+1 day', '+2 days');
        $this->postJson('/api/v1/staff/vehicles/'.$this->vehicle->id.'/blocks', [
            'kind' => 'maintenance', 'label' => 'Service', 'starts_at' => $input['starts_at'], 'ends_at' => $input['ends_at'],
        ])->assertCreated();
        $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $input)->assertConflict();
        $adjacent = $this->rental('+2 days', '+3 days');
        $id = $this->postJson('/api/v1/customer/bookings', $adjacent)->assertCreated()->json('id');
        $this->travel(31)->minutes();
        $this->artisan('fleet:expire-holds')->assertSuccessful();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'status' => 'expired']);
        $this->assertDatabaseMissing('allocations', ['booking_id' => $id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->customer->id, 'type' => 'booking_status']);
        $this->postJson('/api/v1/customer/bookings', [...$adjacent, 'request_key' => Str::uuid()->toString()])->assertCreated();
    }

    public function test_maintenance_work_order_blocks_rentals_and_requires_an_authorized_release(): void
    {
        $path = '/api/v1/staff/maintenance';
        $fleet = '/api/v1/staff/vehicles/'.$this->vehicle->id;
        $window = $this->rental('+2 days', '+3 days');
        $input = ['vehicle_id' => $this->vehicle->id, 'kind' => 'oil', 'title' => 'Oil and filter service',
            'provider' => 'Demo workshop', 'starts_at' => $window['starts_at'], 'ends_at' => $window['ends_at']];
        $this->actingAs($this->customer)->postJson($path, $input)->assertForbidden();
        $earlier = $this->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $otherManager = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $this->otherBranchAgent->branch_id]);
        $this->actingAs($otherManager)->postJson($path, $input)->assertForbidden();
        $this->actingAs($this->owner);
        $this->action($earlier, 'confirmed')->assertOk();
        $order = $this->postJson($path, $input)->assertCreated()->assertJsonPath('status', 'planned')->json();
        $id = $order['id'];
        $transition = $path.'/'.$id.'/transition';
        $this->postJson($path, $input)->assertConflict();
        $this->getJson('/api/v1/staff/calendar?allocation='.$order['allocation_id'])->assertOk()->assertJsonPath('data.0.work_order_id', $id);
        $this->deleteJson('/api/v1/staff/blocks/'.$order['allocation_id'])->assertConflict();
        $this->postJson('/api/v1/catalog/quote', $window)->assertConflict();
        $this->postJson($transition, ['status' => 'in_progress'])->assertConflict();
        $this->actingAs($otherManager)->getJson($path.'?vehicle='.$this->vehicle->id)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($transition, ['status' => 'in_progress'])->assertForbidden();

        $this->actingAs($this->owner);
        $this->action($earlier, 'cancelled', ['reason' => 'Rescheduled'])->assertOk();
        $this->postJson($transition, ['status' => 'in_progress'])->assertOk()->assertJsonPath('status', 'in_progress');
        $this->postJson($transition, ['status' => 'in_progress'])->assertOk();
        $this->assertDatabaseCount('maintenance_work_orders', 1);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'maintenance.in_progress')->count());
        $this->postJson($fleet.'/status', ['status' => 'available'])->assertConflict();
        $this->travel(4)->days();
        $later = $this->rental('+5 days', '+6 days');
        $this->postJson('/api/v1/catalog/quote', $later)->assertConflict();
        $release = ['status' => 'completed', 'closure_notes' => 'Inspected tires and verified road readiness.',
            'parts_cost' => 5000, 'labor_cost' => 2500, 'completed_mileage' => 520, 'next_service_mileage' => 600,
            'next_service_on' => '2027-03-01'];
        $this->postJson($transition, $release)->assertUnprocessable()->assertJsonValidationErrors('inspection_passed');
        $this->postJson($transition, [...$release, 'inspection_passed' => true, 'completed_mileage' => 499])
            ->assertUnprocessable()->assertJsonValidationErrors('completed_mileage');
        $this->postJson($transition, [...$release, 'inspection_passed' => true])->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('released_by', $this->owner->id);
        $this->assertDatabaseMissing('allocations', ['id' => $order['allocation_id']]);
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'status' => 'available', 'mileage' => 520]);
        $this->getJson($path.'?vehicle='.$this->vehicle->id.'&status=completed')->assertOk()
            ->assertJsonPath('data.0.provider', 'Demo workshop')->assertJsonPath('data.0.next_service_mileage', 600)
            ->assertJsonPath('costs.0.total', 7500);
        $this->postJson('/api/v1/catalog/quote', $later)->assertOk();
    }

    public function test_maintenance_reminders_follow_current_service_schedules_and_branch_permissions(): void
    {
        config(['autosphere.maintenance_notice_days' => 14, 'autosphere.maintenance_notice_km' => 500]);
        $branch = $this->vehicle->branch_id;
        $otherBranch = $this->otherBranchAgent->branch_id;
        $manager = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $branch]);
        $otherManager = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $otherBranch]);
        User::factory()->create(['role' => 'branch_manager', 'branch_id' => $branch, 'active' => false]);
        User::factory()->create(['role' => 'rental_agent', 'branch_id' => $branch]);
        $completed = function (string $kind, string $closed, array $targets = []) use ($branch) {
            return DB::table('maintenance_work_orders')->insertGetId([
                'vehicle_id' => $this->vehicle->id, 'branch_id' => $branch, 'created_by' => $this->owner->id, 'released_by' => $this->owner->id,
                'status' => 'completed', 'kind' => $kind, 'title' => 'Demo service', 'currency' => 'MAD',
                'planned_start' => '2027-02-01 09:00:00+00', 'planned_end' => '2027-02-02 10:00:00+00',
                'closed_at' => $closed, ...$targets,
            ]);
        };
        $oldOil = $completed('oil', '2027-02-01', ['next_service_on' => '2027-02-07']);
        $oil = $completed('oil', '2027-02-02', ['next_service_on' => '2027-02-22', 'next_service_mileage' => 1050]);
        $tires = $completed('tires', '2027-02-03', ['next_service_mileage' => 1000]);
        $completed('cleaning', '2027-02-04');
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 4')->assertSuccessful();
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 0')->assertSuccessful();
        $this->assertDatabaseMissing('maintenance_reminder_deliveries', ['work_order_id' => $oldOil]);

        $inbox = '/api/v1/account/notifications';
        $managerNotice = DB::table('maintenance_reminder_deliveries')->where('work_order_id', $oil)->where('user_id', $manager->id)->value('notification_id');
        $ownerNotice = DB::table('maintenance_reminder_deliveries')->where('work_order_id', $oil)->where('user_id', $this->owner->id)->value('notification_id');
        $this->actingAs($this->customer)->getJson($inbox)->assertOk()->assertJsonPath('unread', 0);
        $this->actingAs($manager)->getJson($inbox)->assertOk()->assertJsonPath('unread', 2)
            ->assertJsonFragment(['next_service_on' => '2027-02-22'])->assertJsonFragment(['kind' => 'tires']);
        $this->postJson($inbox.'/'.$ownerNotice.'/read')->assertNotFound();
        $this->postJson($inbox.'/'.$managerNotice.'/read')->assertNoContent();
        $this->getJson($inbox)->assertOk()->assertJsonPath('unread', 1);

        $this->travel(1)->minutes();
        $this->vehicle->update(['mileage' => 1000]);
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 2')->assertSuccessful();
        $this->getJson($inbox)->assertOk()->assertJsonPath('data.0.data.stage', 'due')->assertJsonPath('data.0.data.kind', 'tires');
        $this->assertDatabaseHas('maintenance_reminder_deliveries', ['work_order_id' => $tires, 'stage' => 'due', 'user_id' => $manager->id]);

        $this->vehicle->update(['branch_id' => $otherBranch]);
        $this->getJson($inbox)->assertOk()->assertJsonPath('unread', 0)->assertJsonCount(0, 'data');
        $this->postJson($inbox.'/'.$managerNotice.'/read')->assertNotFound();
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 2')->assertSuccessful();
        $this->actingAs($otherManager)->getJson($inbox)->assertOk()->assertJsonPath('unread', 2);

        $this->travelTo(CarbonImmutable::parse('2027-02-22 09:20:00 UTC'));
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 2')->assertSuccessful();
        $this->getJson($inbox)->assertOk()->assertJsonPath('data.0.data.stage', 'due')->assertJsonPath('data.0.data.kind', 'oil');
        $completed('oil', '2027-02-20');
        $this->getJson($inbox)->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.data.kind', 'tires');
        $this->postJson($inbox.'/read-all')->assertNoContent();
        $this->getJson($inbox)->assertOk()->assertJsonPath('unread', 0);
        $this->artisan('fleet:notify-maintenance')->expectsOutput('Maintenance reminders delivered: 0')->assertSuccessful();
    }

    public function test_cancelling_a_maintenance_plan_releases_only_its_calendar_block(): void
    {
        $this->actingAs($this->owner);
        $path = '/api/v1/staff/maintenance';
        $dates = $this->rental('+1 day', '+2 days');
        $order = $this->postJson($path, [...$dates, 'kind' => 'inspection', 'title' => 'Pre-season inspection'])->assertCreated()->json();
        $legacy = $this->postJson('/api/v1/staff/vehicles/'.$this->vehicle->id.'/blocks', [
            ...$this->rental('+3 days', '+4 days'), 'label' => 'Legacy workshop hold', 'kind' => 'maintenance',
        ])->assertCreated()->json('id');
        $this->postJson($path.'/'.$order['id'].'/transition', ['status' => 'cancelled', 'closure_notes' => 'Workshop changed the appointment.'])
            ->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertDatabaseMissing('allocations', ['id' => $order['allocation_id']]);
        $this->assertDatabaseHas('allocations', ['id' => $legacy]);
        $this->deleteJson('/api/v1/staff/blocks/'.$legacy)->assertNoContent();
        $this->postJson('/api/v1/catalog/quote', $dates)->assertOk();
    }

    public function test_sales_appointments_respect_branch_hours_and_preserve_the_slot_when_rescheduling_fails(): void
    {
        $branch = $this->vehicle->branch_id;
        $settings = ['name' => 'Main', 'city' => 'Casablanca', 'address' => 'Test address', 'active' => true,
            'opening_hours' => array_fill_keys(Branch::DAYS, ['opens' => '09:00', 'closes' => '17:00']),
            'closed_dates' => ['2027-02-10']];
        $this->actingAs($this->owner)->postJson('/api/v1/staff/branches/'.$branch, $settings)->assertOk();
        $sale = $this->actingAs($this->customer)->postJson('/api/v1/customer/sales', [
            'vehicle_id' => $this->vehicle->id, 'kind' => 'test_drive',
        ])->assertCreated()->json('id');
        $transition = '/api/v1/staff/sales/'.$sale.'/transition';
        $appointment = ['status' => 'appointment_scheduled'];
        $salesAgent = User::factory()->create(['role' => 'sales_agent', 'branch_id' => $this->otherBranchAgent->branch_id]);
        $this->actingAs($salesAgent)->postJson($transition, [...$appointment, 'appointment_at' => '2027-02-09T16:00'])->assertForbidden();
        $this->actingAs($this->owner);
        foreach (['2027-02-09T16:30', '2027-02-10T11:00'] as $start) {
            $this->postJson($transition, [...$appointment, 'appointment_at' => $start])->assertUnprocessable()->assertJsonValidationErrors('appointment_at');
        }
        $this->postJson($transition, [...$appointment, 'appointment_at' => '2027-02-09T16:00'])->assertOk();
        $original = DB::table('allocations')->where('sale_id', $sale)->first();
        $this->assertNotNull($original);
        $this->postJson('/api/v1/staff/branches/'.$branch, [...$settings, 'active' => false])->assertConflict();
        $this->postJson('/api/v1/staff/branches/'.$branch, [...$settings, 'closed_dates' => ['2027-02-09']])->assertConflict();
        $this->postJson('/api/v1/staff/vehicles/'.$this->vehicle->id.'/blocks', [
            'kind' => 'maintenance', 'label' => 'Service', 'starts_at' => '2027-02-11T10:00', 'ends_at' => '2027-02-11T11:00',
        ])->assertCreated();
        $this->postJson($transition, [...$appointment, 'appointment_at' => '2027-02-11T10:00'])->assertConflict();
        $this->assertDatabaseHas('allocations', ['id' => $original->id, 'sale_id' => $sale]);
        $this->postJson($transition, [...$appointment, 'appointment_at' => '2027-02-11T12:00'])->assertOk();
        $this->assertDatabaseMissing('allocations', ['id' => $original->id]);
        $this->assertDatabaseHas('allocations', ['sale_id' => $sale, 'starts_at' => RentalDates::parse('2027-02-11T12:00', 'appointment_at')]);
        $this->postJson($transition, ['status' => 'negotiation'])->assertOk();
        $this->assertDatabaseMissing('allocations', ['sale_id' => $sale]);
        $this->postJson('/api/v1/staff/branches/'.$branch, [...$settings, 'closed_dates' => ['2027-02-11']])->assertOk();
    }

    public function test_sale_reservation_waits_for_existing_rental_commitments(): void
    {
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental('+2 days', '+3 days'))->assertCreated()->json('id');
        $sale = $this->postJson('/api/v1/customer/sales', ['vehicle_id' => $this->vehicle->id, 'kind' => 'inquiry'])->assertCreated()->json('id');
        $this->actingAs($this->owner);
        $url = '/api/v1/staff/sales/'.$sale.'/transition';
        $this->postJson($url, ['status' => 'contacted'])->assertOk();
        $this->postJson($url, ['status' => 'negotiation'])->assertOk();
        $this->postJson($url, ['status' => 'reserved', 'agreed_price' => 9000000])->assertConflict();
        $this->action($id, 'cancelled', ['reason' => 'Customer rescheduled'])->assertOk();
        $this->postJson($url, ['status' => 'reserved', 'agreed_price' => 9000000])->assertOk();
        $this->postJson($url, ['status' => 'sold'])->assertUnprocessable();
        $this->postJson($url, ['status' => 'sold', 'paperwork_verified' => true])->assertConflict();
        $paymentUrl = '/api/v1/staff/sales/'.$sale.'/payments';
        $payment = ['request_key' => Str::uuid()->toString(), 'type' => 'deposit', 'method' => 'bank_transfer', 'amount' => 900000];
        $this->postJson($paymentUrl, $payment)->assertOk();
        $this->postJson($paymentUrl, $payment)->assertOk();
        $this->postJson($url, ['status' => 'lost'])->assertConflict();
        $this->getJson('/api/v1/staff/finance')->assertOk()->assertJsonPath('sales_net', 0)->assertJsonPath('reserved_sale_receipts', 900000);
        $receipt = $this->postJson($paymentUrl, [...$payment, 'request_key' => Str::uuid()->toString(), 'type' => 'balance', 'amount' => 8100000])->assertOk()->json('id');
        $this->postJson($url, ['status' => 'sold', 'paperwork_verified' => true])->assertOk();
        $this->postJson($url, ['status' => 'delivered'])->assertOk()->assertJsonPath('status', 'delivered');
        $this->getJson('/api/v1/staff/finance')->assertOk()->assertJsonPath('sales_net', 9000000)->assertJsonPath('reserved_sale_receipts', 0);
        $this->getJson('/api/v1/catalog/vehicles/'.$this->vehicle->slug)->assertNotFound();
        $url = '/api/v1/customer/sales/'.$sale.'/payments/'.$receipt.'/receipt';
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->actingAs($this->customer)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_sales_quotation_is_versioned_and_accessible_to_the_right_customer(): void
    {
        $sale = $this->actingAs($this->customer)->postJson('/api/v1/customer/sales', [
            'vehicle_id' => $this->vehicle->id, 'kind' => 'quotation',
        ])->assertCreated()->json('id');
        $staff = '/api/v1/staff/sales/'.$sale.'/quotations';
        $customer = '/api/v1/customer/sales/'.$sale.'/quotations';
        $body = ['valid_days' => 7, 'discount' => 100000, 'charges' => 50000, 'deposit' => 300000, 'terms' => 'Demo quotation terms.'];
        $this->actingAs($this->owner);
        $first = $this->postJson($staff, $body)->assertCreated()->assertJsonPath('revision', 1)->json('id');
        $latest = $this->postJson($staff, [...$body, 'discount' => 125000])->assertCreated()->assertJsonPath('revision', 2)->json('id');
        $this->getJson($staff)->assertOk()->assertJsonPath('1.status', 'superseded');
        $this->actingAs(User::factory()->create())->getJson($customer)->assertNotFound();
        $this->actingAs($this->customer)->postJson($customer.'/'.$first.'/answer', ['status' => 'accepted'])->assertConflict();
        $this->postJson($customer.'/'.$latest.'/answer', ['status' => 'accepted'])->assertOk()->assertJsonPath('snapshot.total', 8925000);
        $this->get($customer.'/'.$latest.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->owner)->postJson($staff, $body)->assertConflict();
    }

    public function test_customer_support_stays_with_the_customer_and_assigned_branch(): void
    {
        $body = ['branch_id' => $this->vehicle->branch_id, 'subject' => 'Pickup point', 'message' => 'Confirm demo pickup.'];
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/support', $body)->assertCreated()->json('id');
        $agent = User::factory()->create(['role' => 'support', 'branch_id' => $this->otherBranchAgent->branch_id]);
        $this->actingAs($agent)->getJson('/api/v1/staff/support/'.$id)->assertNotFound();
        $this->actingAs($this->owner)->postJson('/api/v1/staff/support/'.$id.'/replies', ['message' => 'Pickup point confirmed.'])->assertCreated();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/customer/support/'.$id)->assertNotFound();
        $this->actingAs($this->customer)->getJson('/api/v1/customer/support/'.$id)->assertOk()
            ->assertJsonPath('ticket.status', 'answered')->assertJsonPath('replies.0.from_staff', true);
        $this->postJson('/api/v1/customer/support/'.$id.'/close')->assertNoContent();
        $this->postJson('/api/v1/customer/support/'.$id.'/replies', ['message' => 'Thank you.'])->assertConflict();
    }

    public function test_private_documents_require_scope_and_explicit_customer_visibility(): void
    {
        Storage::fake('local');
        $booking = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental('+1 day', '+2 days'))
            ->assertCreated()->json('id');
        $payload = ['title' => 'Sample contract', 'kind' => 'contract'];
        $upload = fn () => UploadedFile::fake()->createWithContent('example.pdf', "%PDF-1.4\n%%EOF\n");
        $base = '/api/v1/staff/bookings/'.$booking.'/documents';
        $this->actingAs($this->otherBranchAgent)->postJson($base, [...$payload, 'file' => $upload()])->assertForbidden();
        $this->actingAs($this->owner);
        $private = $this->postJson($base, [...$payload, 'file' => $upload()])->assertCreated()->assertJsonMissingPath('storage_key')->json('id');
        $shared = $this->postJson($base, [...$payload, 'customer_visible' => true, 'file' => $upload()])->assertCreated()->json('id');
        $this->postJson($base, [...$payload, 'file' => UploadedFile::fake()->createWithContent('script.pdf', '<?php echo 1;')])
            ->assertUnprocessable();
        $this->actingAs($this->customer)->getJson('/api/v1/customer/bookings/'.$booking.'/documents')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $shared);
        $this->getJson('/api/v1/customer/documents/'.$private)->assertNotFound();
        $this->get('/api/v1/customer/documents/'.$shared)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->create())->getJson('/api/v1/customer/documents/'.$shared)->assertNotFound();
    }

    public function test_localized_content_keeps_drafts_private_and_honors_scheduling(): void
    {
        $this->actingAs($this->owner);
        $path = '/api/v1/staff/content';
        $base = ['kind' => 'guide', 'slug' => 'fleet-guide', 'locale' => 'en', 'action' => 'draft',
            'content' => ['title' => 'Choose a vehicle', 'body' => 'English guide']];
        $id = $this->postJson($path, $base)->assertOk()->json('id');
        $public = '/api/v1/content?kind=guide&locale=fr&slug=fleet-guide';
        $this->getJson($public)->assertNotFound();
        $this->postJson($path.'/'.$id, [...$base, 'action' => 'publish'])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonPath('locale', 'en');
        $this->postJson($path, [...$base, 'locale' => 'fr', 'action' => 'publish',
            'publish_at' => now(config('autosphere.timezone'))->addHour()->format('Y-m-d\TH:i'),
            'content' => ['title' => 'Choisir un véhicule', 'body' => 'Guide français']])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonPath('locale', 'en');
        $this->travel(2)->hours();
        $this->getJson($public)->assertOk()->assertJsonPath('locale', 'fr')->assertJsonPath('content.title', 'Choisir un véhicule');
        $this->getJson($path.'/'.$id.'/revisions')->assertOk()->assertJsonCount(2);
        $this->actingAs($this->customer)->getJson($path)->assertForbidden();
    }

    public function test_only_moderated_reviews_of_completed_rentals_are_public(): void
    {
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $path = '/api/v1/customer/bookings/'.$id.'/review';
        $input = ['rating' => 5, 'body' => 'Synthetic verification review.'];
        $this->postJson($path, $input)->assertConflict();
        Booking::whereKey($id)->update(['status' => 'completed']);
        $this->postJson($path, $input)->assertCreated();
        $this->postJson($path, $input)->assertConflict();
        $this->getJson('/api/v1/reviews')->assertOk()->assertJsonCount(0);
        $review = DB::table('reviews')->where('booking_id', $id)->value('id');
        $this->actingAs($this->owner)->postJson('/api/v1/staff/reviews/'.$review, ['status' => 'approved'])->assertOk();
        $this->getJson('/api/v1/reviews')->assertOk()->assertJsonCount(1)->assertJsonPath('0.rating', 5);
    }

    public function test_invalid_dates_are_rejected_in_business_timezone(): void
    {
        $this->assertSame('UTC', RentalDates::parse('2027-01-01T12:00', 'starts_at')->timezoneName);
    }

    public function test_one_way_rental_moves_the_vehicle_after_destination_check_in(): void
    {
        $destination = $this->otherBranchAgent->branch_id;
        $input = $this->rental(data: ['return_branch_id' => $destination]);
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $input)->assertCreated()->json('id');
        $future = $this->rental('+2 days', '+3 days');
        $this->postJson('/api/v1/catalog/quote', $future)->assertConflict();
        $this->getJson('/api/v1/catalog?'.http_build_query([
            'mode' => 'rent', 'starts_at' => $future['starts_at'], 'ends_at' => $future['ends_at'],
        ]))->assertOk()->assertJsonPath('total', 0);

        $this->actingAs($this->otherBranchAgent)->getJson('/api/v1/staff/bookings/'.$id)->assertOk();
        $this->action($id, 'confirmed')->assertForbidden();
        $pickupStaff = User::factory()->create(['role' => 'rental_agent', 'branch_id' => $this->vehicle->branch_id]);
        $this->actingAs($pickupStaff);
        $this->action($id, 'confirmed')->assertOk();
        $this->action($id, 'ready_for_pickup')->assertOk();
        foreach (['rental_payment' => 35000, 'deposit_collection' => 50000] as $type => $amount) {
            $this->postJson('/api/v1/staff/bookings/'.$id.'/payments', [
                'request_key' => Str::uuid()->toString(), 'type' => $type, 'amount' => $amount, 'method' => 'cash',
            ])->assertOk();
        }
        $this->action($id, 'active_rental', $this->inspection(500))->assertOk();
        $this->action($id, 'returned', $this->inspection(600))->assertForbidden();
        $this->actingAs($this->otherBranchAgent);
        $this->action($id, 'returned', $this->inspection(600))->assertOk();
        $this->action($id, 'under_inspection')->assertOk();
        $this->action($id, 'completed', ['vehicle_status' => 'available'])->assertOk();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'branch_id' => $destination, 'status' => 'available']);
        $this->actingAs($this->customer)->postJson('/api/v1/catalog/quote', [
            ...$future, 'branch_id' => $destination, 'return_branch_id' => $destination,
        ])->assertOk();
    }

    public function test_pickup_reminder_is_recorded_only_once_for_a_scheduled_pickup(): void
    {
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental('+1 hour', '+1 day'))
            ->assertCreated()->json('id');
        $this->actingAs($this->owner);
        $this->action($id, 'confirmed')->assertOk();
        $this->artisan('fleet:notify-pickups')->assertSuccessful();
        $this->artisan('fleet:notify-pickups')->assertSuccessful();
        $this->assertSame(1, DB::table('notifications')->where('type', 'pickup_reminder')->where('notifiable_id', $this->customer->id)->count());
    }

    public function test_signed_card_settlement_and_refunds_are_idempotent_and_branch_scoped(): void
    {
        config(['card.webhook_secret' => 'whsec_local_fixture_only']);
        $gateway = new class implements CardGateway
        {
            public int $starts = 0;
            public int $refunds = 0;

            public function mode(): string
            {
                return 'sandbox';
            }

            public function createCheckout(object $checkout, string $bookingReference): array
            {
                $this->starts++;
                return [
                    'id' => $this->starts === 1 ? 'cs_test_rental' : 'cs_test_rental_'.$this->starts, 'url' => 'https://checkout.stripe.com/c/pay/test',
                    'client_reference_id' => $checkout->id, 'metadata' => ['autosphere_checkout' => $checkout->id],
                    'currency' => 'mad', 'amount_total' => $checkout->amount, 'livemode' => false,
                ];
            }

            public function createRefund(object $refund, object $checkout): array
            {
                $this->refunds++;
                return ['id' => 're_test_rental', 'payment_intent' => $checkout->payment_intent, 'currency' => 'mad',
                    'amount' => $refund->amount, 'status' => 'pending'];
            }

            public function closeCheckout(object $checkout): array
            {
                return ['id' => $checkout->session_id, 'status' => 'expired', 'client_reference_id' => $checkout->id,
                    'metadata' => ['autosphere_checkout' => $checkout->id], 'currency' => 'mad',
                    'amount_total' => $checkout->amount, 'livemode' => false];
            }
        };
        $this->app->instance(CardGateway::class, $gateway);
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->rental())->assertCreated()->json('id');
        $path = '/api/v1/customer/bookings/'.$id;
        $this->postJson($path.'/checkout')->assertConflict();
        $this->actingAs($this->owner);
        $this->action($id, 'confirmed')->assertOk();
        $this->actingAs(User::factory()->create())->postJson($path.'/checkout')->assertNotFound();
        $this->actingAs($this->customer)->postJson($path.'/checkout')->assertOk();
        $this->postJson($path.'/checkout')->assertOk();
        $this->assertSame(1, $gateway->starts);
        $attempt = DB::table('card_checkouts')->first();
        $this->postJson($path.'/transition', ['status' => 'cancelled', 'reason' => 'Test cancellation'])->assertConflict();
        $this->actingAs($this->owner)->postJson('/api/v1/staff/bookings/'.$id.'/payments', [
            'request_key' => Str::uuid()->toString(), 'type' => 'rental_payment', 'amount' => 1000, 'method' => 'cash',
        ])->assertConflict();
        $event = ['id' => 'evt_paid', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => [
            'id' => 'cs_test_rental', 'object' => 'checkout.session', 'client_reference_id' => $attempt->id,
            'metadata' => ['autosphere_checkout' => $attempt->id], 'livemode' => false, 'currency' => 'mad',
            'amount_total' => 35000, 'payment_status' => 'paid', 'payment_intent' => 'pi_test_rental',
        ]]];
        $this->stripeWebhook($event, valid: false)->assertBadRequest();
        $this->stripeWebhook($event, timestampOffset: -600)->assertBadRequest();
        $wrong = $event;
        $wrong['data']['object']['amount_total'] = 36000;
        $this->stripeWebhook($wrong)->assertConflict();
        $this->assertDatabaseCount('payments', 0);
        $this->stripeWebhook($event)->assertNoContent();
        $this->stripeWebhook($event)->assertNoContent();
        $this->stripeWebhook([...$event, 'id' => 'evt_paid_again'])->assertNoContent();
        $this->assertDatabaseCount('payments', 1);
        $this->actingAs($this->customer)->getJson($path.'/payments')->assertOk()
            ->assertJsonPath('balance', 0)->assertJsonPath('transactions.0.method', 'card')->assertJsonMissingPath('checkouts.0.session_id');

        $refundPath = '/api/v1/staff/bookings/'.$id.'/payments/'.$attempt->id.'/refund';
        $request = ['request_key' => Str::uuid()->toString(), 'amount' => 6000, 'reason' => 'Partial test refund'];
        $this->actingAs($this->otherBranchAgent)->postJson($refundPath, $request)->assertForbidden();
        $this->actingAs($this->owner);
        $refund = $this->postJson($refundPath, $request)->assertOk()->assertJsonPath('status', 'pending')->json('id');
        $this->postJson($refundPath, $request)->assertOk();
        $this->assertSame(1, $gateway->refunds);
        $this->postJson($refundPath, [...$request, 'request_key' => Str::uuid()->toString(), 'amount' => 35000])->assertUnprocessable();
        $refundEvent = ['id' => 'evt_refund', 'object' => 'event', 'type' => 'refund.updated', 'livemode' => false, 'data' => ['object' => [
            'id' => 're_test_rental', 'object' => 'refund', 'metadata' => ['autosphere_refund' => $refund],
            'payment_intent' => 'pi_test_rental', 'currency' => 'mad', 'amount' => 6000, 'status' => 'succeeded',
        ]]];
        $this->stripeWebhook($refundEvent)->assertNoContent();
        $this->stripeWebhook([...$refundEvent, 'id' => 'evt_refund_again'])->assertNoContent();
        $this->assertDatabaseCount('payments', 2);
        $this->actingAs($this->customer)->getJson($path.'/payments')->assertOk()->assertJsonPath('balance', 6000);
        $this->postJson($path.'/checkout')->assertOk();
        $this->postJson($path.'/checkout/cancel')->assertOk()->assertJsonPath('status', 'expired');
        $this->postJson($path.'/checkout/cancel')->assertOk()->assertJsonPath('status', 'closed');
        $this->assertDatabaseHas('card_checkouts', ['session_id' => 'cs_test_rental_2', 'status' => 'expired']);
        $this->assertDatabaseCount('payments', 2);
    }

    private function stripeWebhook(array $event, bool $valid = true, int $timestampOffset = 0)
    {
        $encoded = json_encode($event, JSON_THROW_ON_ERROR);
        $stamp = time() + $timestampOffset;
        $signature = hash_hmac('sha256', $stamp.'.'.$encoded, $valid ? config('card.webhook_secret') : 'different-secret');
        return $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$stamp.',v1='.$signature,
        ], $encoded);
    }

    public function test_coupon_requires_eligibility_and_releases_a_cancelled_redemption(): void
    {
        $dates = $this->rental('+1 day', '+2 days');
        $timezone = config('autosphere.timezone');
        $this->actingAs($this->owner)->postJson('/api/v1/staff/promotions', [
            'name' => 'Drive discount', 'code' => 'DRIVE10', 'type' => 'percent', 'value' => 10,
            'starts_at' => now($timezone)->subDay()->format('Y-m-d\TH:i'), 'ends_at' => now($timezone)->addWeek()->format('Y-m-d\TH:i'),
            'minimum_days' => 1, 'minimum_base' => 30000, 'max_uses' => 1, 'max_per_customer' => 1,
            'branch_id' => $this->vehicle->branch_id, 'active' => true, 'public' => true,
        ])->assertOk();
        $this->getJson('/api/v1/offers')->assertOk()->assertJsonPath('0.code', 'DRIVE10');
        $input = [...$dates, 'coupon' => 'drive10', 'expected_total' => 31500];
        $this->actingAs($this->customer);
        $this->postJson('/api/v1/catalog/quote', $input)->assertOk()->assertJsonPath('discount', 3500)->assertJsonPath('total', 31500);
        $id = $this->postJson('/api/v1/customer/bookings', $input)->assertCreated()->json('id');
        $next = $this->rental('+3 days', '+4 days', ['coupon' => 'DRIVE10', 'expected_total' => 31500]);
        $this->postJson('/api/v1/customer/bookings', $next)->assertConflict();
        $this->postJson('/api/v1/customer/bookings/'.$id.'/transition', ['status' => 'cancelled', 'reason' => 'Plans changed'])->assertOk();
        $this->postJson('/api/v1/customer/bookings', $next)->assertCreated()->assertJsonPath('price_snapshot.discount', 3500);
    }

    public function test_booking_date_changes_recheck_conflicts_and_preserve_prior_terms(): void
    {
        $initial = $this->rental('+1 day', '+2 days');
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $initial)->assertCreated()->json('id');
        $this->actingAs($this->owner);
        $this->action($id, 'confirmed')->assertOk();
        $later = $this->rental('+3 days', '+5 days');
        $body = ['starts_at' => $later['starts_at'], 'ends_at' => $later['ends_at'], 'expected_total' => 70000, 'reason' => 'New arrival time'];
        $changes = '/api/v1/customer/bookings/'.$id.'/changes';
        $this->actingAs($this->customer)->postJson($changes.'/quote', $body)->assertOk()->assertJsonPath('total', 70000);
        $change = $this->postJson($changes, $body)->assertCreated()->json('id');
        $this->assertSame(35000, Booking::findOrFail($id)->price_snapshot['total']);
        $this->actingAs($this->otherBranchAgent);
        $review = '/api/v1/staff/bookings/'.$id.'/changes/'.$change.'/review';
        $this->postJson($review, ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->owner);
        $this->postJson('/api/v1/staff/vehicles/'.$this->vehicle->id.'/blocks', [
            'kind' => 'maintenance', 'label' => 'Service', 'starts_at' => $later['starts_at'], 'ends_at' => $later['ends_at'],
        ])->assertCreated();
        $this->postJson($review, ['status' => 'approved'])->assertConflict();
        $block = DB::table('allocations')->where('kind', 'maintenance')->value('id');
        $this->deleteJson('/api/v1/staff/blocks/'.$block)->assertNoContent();
        $this->postJson($review, ['status' => 'approved'])->assertOk();
        $this->assertSame(70000, Booking::findOrFail($id)->price_snapshot['total']);
        $previous = DB::table('booking_changes')->where('id', $change)->value('previous');
        $this->assertSame(35000, json_decode($previous, true, flags: JSON_THROW_ON_ERROR)['price']['total']);
    }

    public function test_expenses_require_approval_and_respect_branch_scope(): void
    {
        $manager = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $this->vehicle->branch_id]);
        $input = [
            'branch_id' => $this->vehicle->branch_id, 'vehicle_id' => $this->vehicle->id,
            'amount' => 20000, 'category' => 'maintenance', 'description' => 'Scheduled service', 'spent_on' => now()->toDateString(),
            'request_key' => Str::uuid()->toString(),
        ];
        $id = $this->actingAs($manager)->postJson('/api/v1/staff/expenses', $input)->assertCreated()->json('id');
        $this->postJson('/api/v1/staff/expenses', $input)->assertOk()->assertJsonPath('id', $id);
        $this->postJson('/api/v1/staff/expenses/'.$id.'/review', ['status' => 'approved'])->assertForbidden();
        $otherAccountant = User::factory()->create(['role' => 'accountant', 'branch_id' => $this->otherBranchAgent->branch_id]);
        $this->actingAs($otherAccountant)->postJson('/api/v1/staff/expenses/'.$id.'/review', ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->owner);
        $this->getJson('/api/v1/staff/finance')->assertOk()->assertJsonPath('approved_expenses', 0);
        $this->postJson('/api/v1/staff/expenses/'.$id.'/review', ['status' => 'approved'])->assertOk();
        $this->getJson('/api/v1/staff/finance')->assertOk()->assertJsonPath('approved_expenses', 20000)->assertJsonPath('operating_margin', -20000);
        $csv = $this->get('/api/v1/staff/finance?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Reference,Type,Method,"Minor units",Currency,"Recorded at"', $csv);
    }

    private function action(int $id, string $status, array $data = [])
    {
        return $this->postJson('/api/v1/staff/bookings/'.$id.'/transition', ['status' => $status, ...$data]);
    }

    private function inspection(int $km): array
    {
        return ['odometer' => $km, 'energy' => 75, 'condition' => 'Good condition', 'identity_verified' => true,
            'contract_accepted' => true, 'acknowledged' => true];
    }

    private function rental(string $start = '+0 days', string $end = '+1 day', array $data = []): array
    {
        $base = CarbonImmutable::parse('2027-02-08 09:30 UTC')->setTimezone(config('autosphere.timezone'));
        return ['vehicle_id' => $this->vehicle->id, 'branch_id' => $this->vehicle->branch_id, 'return_branch_id' => $this->vehicle->branch_id,
            'starts_at' => $base->modify($start)->format('Y-m-d\TH:i'), 'ends_at' => $base->modify($end)->format('Y-m-d\TH:i'),
            'expected_total' => 35000, 'expected_deposit' => 50000, 'request_key' => Str::uuid()->toString(),
            'payment_method' => 'at_agency', 'phone' => '+212 000 000 000', 'terms_accepted' => true, ...$data];
    }
}
