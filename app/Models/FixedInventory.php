<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedInventory extends Model
{
    protected $fillable = ['sub_admin_id', 'uploaded_file_name', 'uploaded_rows', 'catalog'];

    protected $attributes = ['uploaded_file_name' => ''];

    protected function casts(): array
    {
        return [
            'uploaded_rows' => 'array',
            'catalog' => 'array',
        ];
    }

    public function subAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sub_admin_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FixedInventoryItem::class)->orderBy('id');
    }
}
