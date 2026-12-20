<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Assets held by one VLC (vendor) under one RT No.
 */
class AssetsReport extends Model
{
    use HasRecordState;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['uploaded_on' => 'datetime']
            + array_fill_keys(AssetFields::columns(), 'integer');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(AssetsReportHistory::class)->orderBy('id');
    }
}
