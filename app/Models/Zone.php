<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A zone of the master list managed by Admins. Every Sub Admin has at least
 * one zone; several Sub Admins may share a zone.
 */
class Zone extends Model
{
    use HasRecordState;

    protected $fillable = ['name'];

    public function subAdmins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'sub_admin_zone');
    }
}
