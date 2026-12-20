<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReport extends Model
{
    use HasRecordState;

    protected $fillable = [
        'uploaded_on', 'item_code', 'item_name', 'vlc_uploader_code', 'quantity', 'doc_date',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_on' => 'datetime',
            'doc_date' => 'date',
            'quantity' => 'float',
            'edited' => 'boolean',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(SalesReportHistory::class)->orderBy('id');
    }
}
