<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;

final class Access
{
    public static function booking(User $user, Booking $booking): void
    {
        abort_unless($user->role === 'owner' || ($user->branch_id !== null
            && in_array((int) $user->branch_id, [$booking->branch_id, $booking->return_branch_id], true)), 403);
    }

    public const ROLES = ['owner', 'branch_manager', 'rental_agent', 'sales_agent', 'accountant', 'fleet_manager', 'support', 'content_manager'];

    public static function staff(User $user): void
    {
        abort_unless(in_array($user->role, self::ROLES, true), 403);
    }

    public static function roles(User $user, array $roles): void
    {
        abort_unless($user->role === 'owner' || in_array($user->role, $roles, true), 403);
    }

    public static function scope($query, User $user, string $column = 'branch_id')
    {
        return $user->role === 'owner' ? $query : $query->where($column, $user->branch_id ?? -1);
    }

    public static function branch(User $user, int $branch): void
    {
        abort_unless($user->role === 'owner' || (int) $user->branch_id === $branch, 403);
    }
}
