<?php

use App\Http\Controllers\InternalApplicationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff.role'])->group(function () {
    Route::resource('internal-applications', InternalApplicationController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy']);
});
