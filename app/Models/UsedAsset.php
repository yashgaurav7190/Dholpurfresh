<?php

namespace App\Models;

use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UsedAsset extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['uploaded_on' => 'datetime']
            + array_fill_keys(AssetFields::columns(), 'integer');
    }

    public function subAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sub_admin_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(UsedAssetHistory::class)->orderBy('id');
    }
}
