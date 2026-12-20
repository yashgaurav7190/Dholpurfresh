<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Records that can be disabled (kept, but hidden from supervisors/vendors,
 * not counted and not selectable) and soft deleted (hidden until restored).
 * `disabled` is never mass assignable: see App\Services\RecordStateService.
 */
trait HasRecordState
{
    use SoftDeletes;

    public function initializeHasRecordState(): void
    {
        $this->mergeCasts(['disabled' => 'boolean']);
    }

    public function scopeEnabled(Builder $query): void
    {
        $query->where($this->qualifyColumn('disabled'), false);
    }
}
