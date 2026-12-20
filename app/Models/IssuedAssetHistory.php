<?php

namespace App\Models;

use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;

class IssuedAssetHistory extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'issued_asset_id'];

    protected function casts(): array
    {
        return ['changed_on' => 'datetime']
            + array_fill_keys(AssetFields::columns(), 'integer');
    }
}
