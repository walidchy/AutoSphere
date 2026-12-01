<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Vehicle extends Model
{
    protected $guarded = [];

    protected $hidden = ['internal_notes', 'gallery', 'primaryPhoto'];

    protected $appends = ['image_alt'];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'featured' => 'boolean'];
    }

    public function scopeListed(Builder $query): Builder
    {
        return $query->where('published', true)->whereNotIn('status', ['sold', 'archived', 'in_transit', \App\Services\RentalTransport::OUTBOUND])
            ->whereIn('branch_id', fn ($branches) => $branches->select('id')->from('branches')->where('active', true));
    }

    public function gallery(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'vehicle_media')->orderByPivot('position');
    }

    public function primaryPhoto(): BelongsToMany
    {
        return $this->gallery()->wherePivot('position', 0);
    }

    public function getImageAttribute(?string $legacy): ?string
    {
        return $this->relationLoaded('primaryPhoto') ? ($this->primaryPhoto->first()?->url('small') ?? $legacy) : $legacy;
    }

    public function getImageAltAttribute(): ?string
    {
        return $this->relationLoaded('primaryPhoto') ? $this->primaryPhoto->first()?->alt_text : null;
    }
}
