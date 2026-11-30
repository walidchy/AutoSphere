<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\CustomerUpdateMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CustomerUpdates
{
    public static function record(int $userId, string $type, array $data): void
    {
        DB::table('notifications')->insert([
            'id' => Str::uuid()->toString(), 'type' => $type, 'notifiable_type' => (new User())->getMorphClass(),
            'notifiable_id' => $userId, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (self::mailEnabled()) {
            $user = User::find($userId);
            if ($user?->email_updates && $user->email_verified_at) {
                DB::afterCommit(fn () => $user->notify((new CustomerUpdateMail($type, $data))->locale($user->locale)));
            }
        }
    }

    public static function mailEnabled(): bool
    {
        return config('autosphere.email_delivery') && !config('autosphere.demo')
            && in_array(config('mail.default'), ['smtp', 'ses', 'postmark', 'resend'], true);
    }
}
