<?php

use App\Http\Controllers\ApiDocsController;
use Illuminate\Support\Facades\Route;

// Swagger UI and the OpenAPI file.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('docs/api', [ApiDocsController::class, 'page']);
    Route::get('docs/api.json', [ApiDocsController::class, 'json']);
});

Route::view('/{any?}', 'app')->where('any', '^(?!api|up|storage).*$')->name('spa');
