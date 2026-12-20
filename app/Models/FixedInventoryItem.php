<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedInventoryItem extends Model
{
    use HasRecordState;

    protected $fillable = ['item_name', 'issued_quantity', 'used_quantity'];

    protected function casts(): array
    {
        return [
            'issued_quantity' => 'integer',
            'used_quantity' => 'integer',
        ];
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(FixedInventory::class, 'fixed_inventory_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(FixedInventoryItemHistory::class)->orderBy('id');
    }
}
