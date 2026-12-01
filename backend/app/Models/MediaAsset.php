<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    use HasUuids;

    protected $fillable = ['branch_id', 'uploaded_by', 'title', 'alt_text', 'collection', 'revision', 'width', 'height'];

    public function url(string $variant = 'large', bool $preview = false): string
    {
        return '/api/v1/'.($preview ? 'staff/' : '').'media/'.$this->id.'/'.$variant.'?v='.$this->revision;
    }

    public function photo(bool $preview = false): array
    {
        return [
            'id' => $this->id, 'alt' => $this->alt_text, 'title' => $this->title,
            'small' => $this->url('small', $preview), 'large' => $this->url('large', $preview),
        ];
    }
}
