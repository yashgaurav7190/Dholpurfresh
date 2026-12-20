<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MilkReport extends Model
{
    use HasRecordState;

    protected $fillable = [
        'uploaded_on', 'doc_date', 'shift', 'vlc_uploader_code', 'vlc_name',
        'milk_weight_ltr', 'fat_percentage', 'snf_percentage',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_on' => 'datetime',
            'doc_date' => 'date',
            'milk_weight_ltr' => 'float',
            'fat_percentage' => 'float',
            'snf_percentage' => 'float',
            'edited' => 'boolean',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(MilkReportHistory::class)->orderBy('id');
    }
}
