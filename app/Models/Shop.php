<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Shop extends Model
{
    // Mass-assignment chỉ dùng với dữ liệu đã qua validate hoặc từ service đồng bộ.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'inventory_tracking_from' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function credential(): HasOne
    {
        return $this->hasOne(ShopCredential::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function platformProducts(): HasMany
    {
        return $this->hasMany(PlatformProduct::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class);
    }

    public function syncStates(): HasMany
    {
        return $this->hasMany(ShopSyncState::class);
    }
}
