<?php

namespace App\Models;

use App\Models\Concerns\HasRecordState;
use Illuminate\Database\Eloquent\Model;

/**
 * A master milk collection route (table `routes`).
 */
class CollectionRoute extends Model
{
    use HasRecordState;

    protected $table = 'routes';

    protected $fillable = ['route'];
}
