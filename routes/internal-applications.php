<?php

use App\Http\Controllers\HeatRecoveryDataController;
use App\Http\Controllers\InternalApplicationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff.role'])->group(function () {
    Route::get('internal-applications/{internalApplication}/data/weather', [HeatRecoveryDataController::class, 'weather'])->middleware('throttle:12,1')->name('internal-applications.data.weather');
    Route::get('internal-applications/{internalApplication}/data/certificate-price', [HeatRecoveryDataController::class, 'price'])->middleware('throttle:12,1')->name('internal-applications.data.price');
    Route::resource('internal-applications', InternalApplicationController::class)
        ->only(['index', 'show', 'store', 'update', 'destroy']);
});
