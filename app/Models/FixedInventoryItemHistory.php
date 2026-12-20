<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixedInventoryItemHistory extends Model
{
    public $timestamps = false;

    protected $fillable = ['action', 'quantity', 'changed_by', 'changed_on', 'note'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'changed_on' => 'datetime',
        ];
    }
}
