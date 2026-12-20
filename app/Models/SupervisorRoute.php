<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupervisorRoute extends Model
{
    protected $fillable = ['route', 'position'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
