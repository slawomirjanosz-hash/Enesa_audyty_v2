<?php

use App\Modules\Orders\Http\OrderController;
use App\Modules\Orders\Http\OrderMailController;
use App\Modules\Orders\Http\OrderSettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('zlecenia')->name('orders.')->middleware(['auth', 'staff.role', 'app.module:orders'])->group(function () {
    Route::get('/', [OrderController::class, 'index'])->name('index');
    Route::get('/nowe', [OrderController::class, 'create'])->name('create');
    Route::post('/', [OrderController::class, 'store'])->name('store');
    Route::get('/moje-zadania', [OrderController::class, 'mine'])->name('mine');
    Route::get('/dashboard', [OrderController::class, 'dashboard'])->name('dashboard');
    Route::get('/klienci', [OrderController::class, 'clients'])->name('clients');
    Route::post('/klienci', [OrderController::class, 'clientStore'])->name('clients.store');
    Route::get('/ustawienia', [OrderSettingsController::class, 'index'])->name('settings');
    Route::post('/ustawienia/ai', [OrderSettingsController::class, 'ai'])->name('settings.ai');
    Route::post('/ustawienia/skrzynki', [OrderSettingsController::class, 'mailbox'])->name('settings.mailbox');
    Route::post('/ustawienia/skrzynki/{mailbox}/reguly', [OrderSettingsController::class, 'rule'])->name('settings.rule');
    Route::post('/ustawienia/skrzynki/{mailbox}/test/{kind}', [OrderSettingsController::class, 'test'])->whereIn('kind', ['imap', 'smtp'])->name('settings.test');
    Route::post('/ustawienia/skrzynki/{mailbox}/sync', [OrderSettingsController::class, 'sync'])->name('settings.sync');
    Route::get('/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
    Route::put('/{order}', [OrderController::class, 'update'])->name('update');
    Route::post('/{order}/zadania', [OrderController::class, 'taskStore'])->name('tasks.store');
    Route::put('/{order}/zadania/{task}', [OrderController::class, 'taskUpdate'])->name('tasks.update');
    Route::post('/{order}/czas', [OrderController::class, 'time'])->name('time');
    Route::post('/{order}/notatki', [OrderController::class, 'note'])->name('note');
    Route::post('/{order}/postepowania', [OrderController::class, 'proceeding'])->name('proceedings');
    Route::post('/{order}/dokumenty', [OrderController::class, 'upload'])->name('upload');
    Route::get('/{order}/dokumenty/{document}', [OrderController::class, 'download'])->name('download');
    Route::get('/{order}/raport', [OrderController::class, 'report'])->name('report');
    Route::post('/{order}/wiadomosci', [OrderMailController::class, 'store'])->name('messages.store');
    Route::post('/{order}/wiadomosci/{message}/analiza', [OrderMailController::class, 'analyze'])->name('messages.analyze');
    Route::post('/{order}/wiadomosci/{message}/przypisz', [OrderMailController::class, 'move'])->name('messages.move');
    Route::post('/{order}/wiadomosci/{message}/odpowiedz', [OrderMailController::class, 'reply'])->name('messages.reply');
});
