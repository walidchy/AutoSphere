<?php

use App\Models\Booking;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Availability;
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
    Booking::where('status', 'active_rental')->where('ends_at', '<', now())->chunkById(100, function ($bookings) {
        foreach ($bookings as $booking) {
            DB::transaction(function () use ($booking) {
                if (Booking::whereKey($booking->id)->where('status', 'active_rental')->update(['status' => 'overdue'])) {
                    DB::table('audit_events')->insert(['action' => 'booking.overdue', 'subject' => 'booking',
                        'subject_id' => $booking->id, 'branch_id' => $booking->branch_id, 'created_at' => now()]);
                }
            }, 3);
        }
    });
})->purpose('Mark active rentals past their scheduled return');

Schedule::command('fleet:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('fleet:mark-overdue')->everyFiveMinutes()->withoutOverlapping();
