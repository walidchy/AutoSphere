<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalDates;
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

    public function test_prices_use_weekly_pack_and_category_options(): void
    {
        $option = DB::table('rental_options')->insertGetId(['name' => 'Driver', 'price' => 5000, 'per_day' => true, 'active' => true]);
        $quote = $this->rental('+1 day', '+9 days', ['options' => [$option]]);
        $this->postJson('/api/v1/catalog/quote', $quote)->assertOk()
            ->assertJsonPath('days', 8)->assertJsonPath('base', 225000)->assertJsonPath('total', 265000)->assertJsonPath('deposit', 50000);
        $this->postJson('/api/v1/catalog/quote', [...$quote, 'options' => [9999]])->assertUnprocessable();
        $this->postJson('/api/v1/catalog/quote', [...$quote, 'starts_at' => '2027-02-31T10:00'])->assertUnprocessable();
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
        $this->postJson('/api/v1/customer/bookings', [...$adjacent, 'request_key' => Str::uuid()->toString()])->assertCreated();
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
        $this->postJson($url, ['status' => 'sold', 'paperwork_verified' => true])->assertOk();
        $this->getJson('/api/v1/catalog/vehicles/'.$this->vehicle->slug)->assertNotFound();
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
