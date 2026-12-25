<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = ['code', 'name', 'site', 'floor', 'room', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class, 'to_location_id');
    }

    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class, 'from_location_id');
    }
}
