<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $guarded = [];

    protected $hidden = ['request_key', 'request_hash', 'transport_addresses', 'transport_progress'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'price_snapshot' => 'array', 'terms_snapshot' => 'array', 'transport_addresses' => 'array', 'transport_progress' => 'array'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
