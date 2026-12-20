<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IssuedAsset extends Model
{
    use HasRecordState;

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
        return $this->hasMany(IssuedAssetHistory::class)->orderBy('id');
    }
}
