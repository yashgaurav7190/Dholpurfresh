<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MilkVanTimetable extends Model
{
    protected $fillable = ['sub_admin_id', 'original_file_name', 'sheet_name', 'columns', 'uploaded_at'];

    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'uploaded_at' => 'datetime',
        ];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(MilkVanTimetableRow::class)->orderBy('position')->orderBy('id');
    }
}
