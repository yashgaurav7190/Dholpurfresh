<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MilkReportHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'doc_date', 'shift', 'vlc_uploader_code', 'vlc_name',
        'milk_weight_ltr', 'fat_percentage', 'snf_percentage', 'edited_on',
    ];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'milk_weight_ltr' => 'float',
            'fat_percentage' => 'float',
            'snf_percentage' => 'float',
            'edited_on' => 'datetime',
        ];
    }
}
