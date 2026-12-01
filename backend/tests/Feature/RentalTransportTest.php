<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RentalTransportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private User $pickupAgent;

    private User $returnAgent;

    private Vehicle $vehicle;

    private int $destination;

    private CarbonImmutable $pickup;

    private CarbonImmutable $return;

    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        $now = CarbonImmutable::parse('2027-04-08 09:00 UTC');
        $this->travelTo($now);
        $origin = DB::table('branches')->insertGetId(['name' => 'West', 'city' => 'Demo West', 'address' => 'Demo address']);
        $this->destination = DB::table('branches')->insertGetId(['name' => 'East', 'city' => 'Demo East', 'address' => 'Demo address']);
        $category = DB::table('categories')->insertGetId(['name' => 'Compact', 'slug' => 'compact']);
        $this->owner = User::factory()->create(['role' => 'owner']);
        $this->customer = User::factory()->create();
        $this->pickupAgent = User::factory()->create(['role' => 'rental_agent', 'branch_id' => $origin]);
        $this->returnAgent = User::factory()->create(['role' => 'rental_agent', 'branch_id' => $this->destination]);
        $this->vehicle = Vehicle::create(['branch_id' => $origin, 'category_id' => $category, 'reference' => 'TRANS-001',
            'slug' => 'transport-test', 'brand' => 'Dacia', 'model' => 'Sandero', 'year' => 2025, 'daily_rate' => 35000,
            'deposit' => 50000, 'mileage' => 1000, 'published' => true, 'buffer_minutes' => 20]);
        $this->pickup = $now->addHours(2);
        $this->return = $this->pickup->addDay();
        $delivery = DB::table('delivery_zones')->insertGetId(['branch_id' => $origin, 'name' => 'West centre', 'postal_prefix' => '20',
            'delivery_fee' => 15000, 'travel_minutes' => 30]);
        $collection = DB::table('delivery_zones')->insertGetId(['branch_id' => $this->destination, 'name' => 'East centre', 'postal_prefix' => '90',
            'collection_fee' => 10000, 'travel_minutes' => 40]);
        $this->input = ['vehicle_id' => $this->vehicle->id, 'branch_id' => $origin, 'return_branch_id' => $this->destination,
            'starts_at' => $this->local($this->pickup), 'ends_at' => $this->local($this->return),
            'delivery' => ['zone_id' => $delivery, 'address' => 'Fictional 22 Demo Street', 'postcode' => '20012'],
            'collection' => ['zone_id' => $collection, 'address' => 'Fictional 9 Sample Square', 'postcode' => '90012'],
            'phone' => '+212 600 000 000', 'payment_method' => 'at_agency', 'request_key' => Str::uuid()->toString(),
            'terms_accepted' => true, 'expected_total' => 60000, 'expected_deposit' => 50000];
    }

    public function test_zone_validation_pricing_travel_capacity_and_address_access(): void
    {
        $quote = '/api/v1/catalog/quote';
        $queue = '/api/v1/customer/bookings';
        $this->getJson('/api/v1/catalog/meta')->assertJsonCount(2, 'delivery_zones');
        $this->postJson($quote, $this->input)->assertOk()->assertJsonPath('total', 60000)
            ->assertJsonPath('transport.delivery.fee', 15000)->assertJsonPath('transport.collection.fee', 10000)
            ->assertJsonMissingPath('transport.delivery.address');
        $this->postJson($quote, [...$this->input, 'delivery' => [...$this->input['delivery'], 'postcode' => '90012']])
            ->assertUnprocessable()->assertJsonValidationErrors(['delivery.zone_id']);
        $this->postJson($quote, [...$this->input, 'delivery' => ['zone_id' => 1]])
            ->assertUnprocessable();

        $this->actingAs($this->customer)->postJson($queue, [...$this->input, 'expected_total' => 35000])->assertConflict();
        $id = $this->postJson($queue, $this->input)->assertCreated()->assertJsonMissingPath('transport_addresses')->json('id');
        $allocation = DB::table('allocations')->where('booking_id', $id)->first();
        $this->assertTrue($this->pickup->subMinutes(30)->equalTo(CarbonImmutable::parse($allocation->starts_at)));
        $this->assertTrue($this->return->addHour()->equalTo(CarbonImmutable::parse($allocation->ends_at)));
        $this->postJson($queue, $this->input)->assertOk()->assertJsonPath('id', $id);
        $this->postJson($queue, [...$this->input, 'delivery' => [...$this->input['delivery'], 'address' => 'Different 33 Test Street']])->assertConflict();

        $competing = ['vehicle_id' => $this->vehicle->id, 'branch_id' => $this->vehicle->branch_id, 'return_branch_id' => $this->vehicle->branch_id,
            'starts_at' => $this->local($this->pickup->subMinutes(90)), 'ends_at' => $this->local($this->pickup->subMinutes(25))];
        $this->postJson($quote, $competing)->assertConflict();
        $this->getJson($queue.'/'.$id)->assertJsonPath('transport.delivery.address', 'Fictional 22 Demo Street');
        $staff = '/api/v1/staff/bookings';
        $this->actingAs($this->returnAgent)->getJson($staff.'/'.$id)->assertOk()
            ->assertJsonMissingPath('transport.delivery')->assertJsonPath('transport.collection.address', 'Fictional 9 Sample Square');
        $this->actingAs($this->pickupAgent)->getJson($staff.'/'.$id)->assertOk()->assertJsonMissingPath('transport.collection');
        $this->getJson($staff.'?transport=1')->assertJsonPath('total', 1)->assertJsonMissingPath('data.0.transport_addresses');
        $this->getJson('/api/v1/staff/delivery-zones')->assertForbidden();
    }

    public function test_staff_dispatch_recovery_collection_and_invoice_exclude_driver_time_and_mileage(): void
    {
        $id = $this->actingAs($this->customer)->postJson('/api/v1/customer/bookings', $this->input)->assertCreated()->json('id');
        $root = '/api/v1/staff/bookings/'.$id;
        $transition = $root.'/transition';
        $transport = $root.'/transport';
        $this->actingAs($this->pickupAgent)->postJson($transition, ['status' => 'confirmed'])->assertOk();
        foreach (['rental_payment' => 60000, 'deposit_collection' => 50000] as $type => $amount) {
            $this->postJson($root.'/payments', ['type' => $type, 'amount' => $amount, 'method' => 'cash', 'request_key' => Str::uuid()->toString()])->assertOk();
        }
        $this->postJson($transition, ['status' => 'ready_for_pickup'])->assertOk();
        $this->postJson($transport, ['action' => 'dispatch'])->assertConflict();
        $this->travelTo($this->pickup->subMinutes(25));
        $this->actingAs($this->returnAgent)->postJson($transport, ['action' => 'dispatch'])->assertForbidden();
        $this->actingAs($this->pickupAgent)->postJson($transport, ['action' => 'dispatch'])->assertOk();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'status' => 'delivery_outbound']);
        $this->postJson($transport, ['action' => 'dispatch'])->assertOk();
        $this->assertSame(1, DB::table('audit_events')->where('action', 'booking.transport_dispatch')->count());
        $this->postJson($transition, ['status' => 'cancelled', 'reason' => 'Customer unavailable'])->assertConflict();
        $this->postJson($transport, ['action' => 'recover'])->assertOk()->assertJsonPath('delivery.recorded_at', null);
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'status' => 'available']);
        $this->postJson($transport, ['action' => 'dispatch'])->assertOk();

        $handoff = ['status' => 'active_rental', 'odometer' => 1000, 'energy' => 90, 'condition' => 'No damage at customer handover.',
            'identity_verified' => true, 'contract_accepted' => true, 'acknowledged' => true];
        $this->travelTo($this->pickup);
        $this->postJson($transition, $handoff)->assertOk();
        $requests = '/api/v1/customer/bookings/'.$id.'/changes/quote';
        $this->actingAs($this->customer)->postJson($requests, [
            'starts_at' => $this->local($this->pickup), 'ends_at' => $this->local($this->return->addDay()),
        ])->assertOk()->assertJsonPath('transport.collection.fee', 10000)->assertJsonPath('total', 95000);

        $this->travelTo($this->return);
        $return = ['status' => 'returned', 'odometer' => 1275, 'energy' => 70, 'condition' => 'Arrived at branch after collection.', 'acknowledged' => true];
        $this->actingAs($this->returnAgent)->postJson($transition, $return)->assertConflict();
        $check = ['action' => 'collect', 'odometer' => 1255, 'energy' => 72, 'condition' => 'Collected with no damage.', 'acknowledged' => true];
        $this->postJson($transport, [...$check, 'odometer' => 900])->assertUnprocessable();
        $this->actingAs($this->pickupAgent)->postJson($transport, $check)->assertForbidden();
        $this->actingAs($this->returnAgent)->postJson($transport, $check)->assertOk();
        $this->travelTo($this->return->addMinutes(35));
        $this->artisan('fleet:mark-overdue')->assertSuccessful();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'status' => 'active_rental']);
        $this->postJson($transition, $return)->assertOk();
        $this->postJson($transition, ['status' => 'under_inspection'])->assertOk();
        $this->postJson($transition, ['status' => 'completed', 'vehicle_status' => 'available'])->assertOk();
        $snapshot = json_decode(DB::table('invoices')->where('booking_id', $id)->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1000, $snapshot['mileage_charge']);
        $this->assertSame(0, $snapshot['late_charge']);
        $this->assertSame(61000, $snapshot['total']);
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicle->id, 'branch_id' => $this->destination, 'mileage' => 1275]);
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('autosphere.timezone'))->format('Y-m-d\TH:i');
    }
}
