<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function record(User $actor, string $action, string $subject, int|string $id, ?int $branch = null, array $details = []): void
    {
        DB::table('audit_events')->insert([
            'user_id' => $actor->id, 'branch_id' => $branch, 'action' => $action,
            'subject' => $subject, 'subject_id' => $id, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
