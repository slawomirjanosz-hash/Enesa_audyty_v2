<?php

use App\Modules\DocumentEngine\Http\DocumentController;
use App\Modules\DocumentEngine\Http\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'can:document-engine.use'])->prefix('generator-dokumentow')->name('document-engine.')->group(function () {
    Route::get('/szablony', [TemplateController::class, 'index'])->name('templates');
    Route::post('/szablony', [TemplateController::class, 'store'])->name('templates.store');
    Route::get('/szablony/{template}', [TemplateController::class, 'edit'])->name('templates.edit');
    Route::post('/szablony/{template}/wersje', [TemplateController::class, 'version'])->name('templates.version');
    Route::patch('/szablony/{template}', [TemplateController::class, 'update'])->name('templates.update');
    Route::get('/szablony/{template}/wersje/{version}/docx', [TemplateController::class, 'download'])->name('templates.download');
    Route::get('/nowy', [DocumentController::class, 'create'])->name('create');
    Route::post('/', [DocumentController::class, 'store'])->name('store');
    Route::get('/{document}', [DocumentController::class, 'show'])->whereNumber('document')->name('show');
    Route::post('/{document}/wersje', [DocumentController::class, 'revise'])->name('revise');
    Route::post('/{document}/wersje/{version}/zatwierdz', [DocumentController::class, 'approve'])->name('approve');
    Route::get('/{document}/wersje/{version}/{format}', [DocumentController::class, 'download'])->whereIn('format', ['docx', 'pdf'])->name('download');
});
