<?php

namespace App\Models;

use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;

class UsedAssetHistory extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'used_asset_id'];

    protected function casts(): array
    {
        return ['changed_on' => 'datetime']
            + array_fill_keys(AssetFields::columns(), 'integer');
    }
}
