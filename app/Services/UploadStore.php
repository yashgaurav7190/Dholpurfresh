<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Keeps a private copy of each processed Excel upload (the Node app kept them
 * under Uploads/ExcelFiles). Files are never web accessible.
 */
class UploadStore
{
    public function keep(UploadedFile $file, string $folder, int $userId): ?string
    {
        $name = now()->format('YmdHis').'-'.Str::random(6).'-'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$file->getClientOriginalExtension();

        $path = $file->storeAs("uploads/{$folder}/{$userId}", $name, config('dholpur.uploads.disk'));

        return $path === false ? null : $path;
    }
}
