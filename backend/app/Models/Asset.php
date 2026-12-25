<?php

namespace App\Models;

use App\Enums\AssetCondition;
use App\Enums\AssetStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Asset extends Model
{
    protected $fillable = ['name', 'manufacturer', 'model', 'serial_number', 'purchased_on', 'warranty_expires_on'];

    protected $hidden = ['purchase_cost'];

    protected $attributes = ['status' => 'available'];

    public function setAssetTagAttribute(string $value): void
    {
        $tag = mb_strtoupper(trim($value));

        if ($this->exists && $tag !== $this->getRawOriginal('asset_tag')) {
            throw new \LogicException('Asset tags cannot be changed.');
        }

        $this->attributes['asset_tag'] = $tag;
    }

    public function setSerialNumberAttribute(?string $value): void
    {
        $serial = mb_strtoupper(trim($value ?? ''));
        $this->attributes['serial_number'] = $serial === '' ? null : $serial;
    }

    public function setManufacturerAttribute(string $value): void
    {
        $this->attributes['manufacturer'] = trim($value);
    }

    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'condition' => AssetCondition::class,
            'purchased_on' => 'date',
            'warranty_expires_on' => 'date',
            'retired_at' => 'datetime',
            'purchase_cost' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->whereNull('returned_at');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function openMaintenance(): HasOne
    {
        return $this->hasOne(MaintenanceRecord::class)->whereNull('completed_at');
    }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'asset_ticket')
            ->using(AssetTicket::class)
            ->withPivot(['linked_by', 'linked_at', 'unlinked_by', 'unlinked_at'])
            ->wherePivotNull('unlinked_at');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(AssetActivity::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
