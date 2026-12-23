<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The series behind the operations dashboard: the days ahead, each branch's fleet and the next handovers. */
final class OperationsReport
{
    /** A longer period is reported by its totals only. */
    public const MAX_DAYS = 62;

    /**
     * Pickups and returns for every business day of the period, days without any included.
     *
     * @return list<array{date: string, pickups: int, returns: int}>
     */
    public function schedule(Builder $pickups, Builder $returns, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = config('autosphere.timezone');
        $first = $from->setTimezone($timezone)->startOfDay();
        $last = $to->subSecond()->setTimezone($timezone)->startOfDay();
        if ($first->diffInDays($last) >= self::MAX_DAYS) {
            return [];
        }
        $count = fn (Builder $query, string $column) => $query->where($column, '>=', $from)->where($column, '<', $to)->toBase()
            ->selectRaw("to_char($column at time zone ?, 'YYYY-MM-DD') as day, count(*) as total", [$timezone])->groupBy('day')->pluck('total', 'day');
        $out = $count(clone $pickups, 'starts_at');
        $back = $count(clone $returns, 'ends_at');
        $days = [];
        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            $key = $day->toDateString();
            $days[] = ['date' => $key, 'pickups' => (int) ($out[$key] ?? 0), 'returns' => (int) ($back[$key] ?? 0)];
        }

        return $days;
    }

    /**
     * Where the fleet stands, grouped by branch or by category.
     *
     * @return list<array{id: int, fleet: int, available: int, rented: int, maintenance: int}>
     */
    public function fleetBy(string $column, Builder $vehicles, Builder $available): array
    {
        $states = (clone $vehicles)->whereNotIn('status', ['sold', 'archived'])->toBase()
            ->selectRaw("$column as id, count(*) as fleet, count(*) filter (where status = 'rented') as rented, count(*) filter (where status = 'maintenance') as maintenance")
            ->groupBy($column)->orderBy($column)->get();
        $free = (clone $available)->toBase()->selectRaw("$column as id, count(*) as total")->groupBy($column)->pluck('total', 'id');

        return $states->map(fn ($row) => ['id' => (int) $row->id, 'fleet' => (int) $row->fleet, 'available' => (int) ($free[$row->id] ?? 0),
            'rented' => (int) $row->rented, 'maintenance' => (int) $row->maintenance])->all();
    }

    /** The next cars to hand over or take back, soonest first. Only for staff who may open reservations. */
    public function handovers(User $actor, Builder $pickups, Builder $returns, int $limit = 6): Collection
    {
        if (!in_array($actor->role, ['owner', 'branch_manager', 'rental_agent', 'accountant', 'support'], true)) {
            return collect();
        }
        $now = CarbonImmutable::now();
        $next = fn (Builder $query, string $column, string $kind) => $query->with('vehicle.primaryPhoto')->where($column, '>=', $now)
            ->orderBy($column)->orderBy('id')->limit($limit)->get()->map(fn ($booking) => [
                'kind' => $kind, 'booking' => $booking->id, 'reference' => $booking->reference, 'at' => $booking->{$column},
                'branch_id' => $kind === 'pickup' ? $booking->branch_id : $booking->return_branch_id,
                'vehicle' => $booking->vehicle->brand.' '.$booking->vehicle->model, 'image' => $booking->vehicle->image,
            ]);

        return $next(clone $pickups, 'starts_at', 'pickup')->concat($next(clone $returns, 'ends_at', 'return'))
            ->sortBy(fn ($entry) => CarbonImmutable::parse($entry['at'])->getTimestamp())->take($limit)->values();
    }
}
