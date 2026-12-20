<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail entry.
 */
class History extends Model
{
    protected $fillable = [
        'actor_id', 'actor_role', 'action_type', 'target_type', 'target_id',
        'details', 'before', 'after', 'message', 'sub_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
