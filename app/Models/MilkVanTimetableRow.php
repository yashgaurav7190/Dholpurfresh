<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MilkVanTimetableRow extends Model
{
    use HasRecordState;

    protected $fillable = ['route_number', 'position', 'data'];

    public function timetable(): BelongsTo
    {
        return $this->belongsTo(MilkVanTimetable::class, 'milk_van_timetable_id');
    }

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
