<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    protected $fillable = [
        'name', 'city', 'address', 'latitude', 'longitude', 'active',
        'phone', 'email', 'pickup_instructions', 'return_instructions', 'opening_hours', 'closed_dates',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'opening_hours' => 'array', 'closed_dates' => 'array'];
    }

    public function openAt(CarbonInterface $time): bool
    {
        $local = $time->avoidMutation()->setTimezone(config('autosphere.timezone'));
        if (!$this->active || in_array($local->toDateString(), $this->closed_dates ?? [], true)) {
            return false;
        }
        if ($this->opening_hours === null) {
            return true;
        }

        $hours = $this->opening_hours[strtolower($local->format('l'))] ?? null;
        $clock = $local->format('H:i');

        return $hours && $clock >= $hours['opens'] && $clock < $hours['closes'];
    }
}
