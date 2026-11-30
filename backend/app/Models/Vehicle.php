<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    protected $guarded = [];

    protected $hidden = ['internal_notes'];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'featured' => 'boolean'];
    }

    public function scopeListed(Builder $query): Builder
    {
        return $query->where('published', true)->whereNotIn('status', ['sold', 'archived', 'in_transit'])
            ->whereIn('branch_id', fn ($branches) => $branches->select('id')->from('branches')->where('active', true));
    }
}
