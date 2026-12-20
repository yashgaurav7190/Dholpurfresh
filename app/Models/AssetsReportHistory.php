<?php

namespace App\Models;

use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;

class AssetsReportHistory extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'assets_report_id'];

    protected function casts(): array
    {
        return ['changed_on' => 'datetime']
            + array_fill_keys(AssetFields::columns(), 'integer');
    }
}
