<?php

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Availability;
use App\Services\CustomerUpdates;
use App\Services\MaintenanceReminders;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('autosphere:create-owner', function () {
    $input = [
        'name' => $this->ask('Owner name'), 'email' => strtolower(trim((string) $this->ask('Owner email'))),
        'password' => $this->secret('Choose a password'),
    ];
    $data = Validator::make($input, [
        'name' => 'required|string|max:100', 'email' => 'required|email|max:254|unique:users',
        'password' => ['required', 'string', 'max:128', Password::min(12)],
    ])->validate();
    (new User)->forceFill([...$data, 'role' => 'owner'])->save();
    $this->info('Owner account created.');
})->purpose('Provision an AutoSphere owner from a trusted terminal');

Artisan::command('fleet:expire-holds', function (Availability $availability) {
    $vehicles = DB::table('allocations')->where('expires_at', '<=', now())->distinct()->pluck('vehicle_id');
    foreach ($vehicles as $id) {
        DB::transaction(function () use ($id, $availability) {
            $availability->expire(Vehicle::lockForUpdate()->findOrFail($id));
        }, 3);
    }
})->purpose('Release expired vehicle holds');

Artisan::command('fleet:mark-overdue', function () {
    Booking::where('status', 'active_rental')->where('ends_at', '<', now())
        ->whereNull('transport_progress->collection->at')->chunkById(100, function ($bookings) {
        foreach ($bookings as $booking) {
            DB::transaction(function () use ($booking) {
                if (Booking::whereKey($booking->id)->where('status', 'active_rental')
                    ->whereNull('transport_progress->collection->at')->update(['status' => 'overdue'])) {
                    DB::table('audit_events')->insert(['action' => 'booking.overdue', 'subject' => 'booking',
                        'subject_id' => $booking->id, 'branch_id' => $booking->branch_id, 'created_at' => now()]);
                    CustomerUpdates::record($booking->user_id, 'booking_status', [
                        'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference, 'status' => 'overdue',
                    ]);
                }
            }, 3);
        }
    });
})->purpose('Mark active rentals past their scheduled return');

Artisan::command('fleet:notify-pickups', function () {
    $ready = ['confirmed', 'ready_for_pickup'];
    Booking::whereIn('status', $ready)->whereBetween('starts_at', [now(), now()->addDay()])->chunkById(100, function ($bookings) use ($ready) {
        foreach ($bookings as $entry) {
            DB::transaction(function () use ($entry, $ready) {
                $booking = Booking::whereKey($entry->id)->whereIn('status', $ready)
                    ->whereBetween('starts_at', [now(), now()->addDay()])->lockForUpdate()->first();
                if (!$booking) {
                    return;
                }
                $pickup = $booking->starts_at->toISOString();
                $sent = DB::table('audit_events')->where('action', 'notification.pickup_reminder')->where('subject', 'booking')
                    ->where('subject_id', (string) $booking->id)->whereRaw("details->>'pickup_at' = ?", [$pickup])->exists();
                if (!$sent) {
                    CustomerUpdates::record($booking->user_id, 'pickup_reminder', [
                        'section' => 'booking', 'id' => $booking->id, 'reference' => $booking->reference, 'pickup_at' => $pickup,
                    ]);
                    DB::table('audit_events')->insert(['action' => 'notification.pickup_reminder', 'subject' => 'booking',
                        'subject_id' => $booking->id, 'branch_id' => $booking->branch_id,
                        'details' => json_encode(['pickup_at' => $pickup], JSON_THROW_ON_ERROR), 'created_at' => now()]);
                }
            }, 3);
        }
    });
})->purpose('Remind customers of pickups in the next 24 hours');

Artisan::command('fleet:notify-maintenance', function (MaintenanceReminders $reminders) {
    $this->info('Maintenance reminders delivered: '.$reminders->send());
})->purpose('Send in-app service reminders to responsible fleet staff');

Schedule::command('fleet:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('fleet:mark-overdue')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('fleet:notify-pickups')->everyTenMinutes()->withoutOverlapping();
Schedule::command('fleet:notify-maintenance')->hourly()->withoutOverlapping();
