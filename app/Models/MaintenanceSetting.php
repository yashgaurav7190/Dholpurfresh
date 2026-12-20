<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceSetting extends Model
{
    protected $fillable = ['is_maintenance_mode'];

    protected function casts(): array
    {
        return ['is_maintenance_mode' => 'boolean'];
    }

    public static function enabled(): bool
    {
        return (bool) static::query()->value('is_maintenance_mode');
    }

    public static function set(bool $enabled): void
    {
        $row = static::query()->first() ?? new static;
        $row->is_maintenance_mode = $enabled;
        $row->save();
    }
}
