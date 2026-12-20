<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReportHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'item_code', 'item_name', 'vlc_uploader_code', 'quantity', 'doc_date', 'edited_on',
    ];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'quantity' => 'float',
            'edited_on' => 'datetime',
        ];
    }
}
