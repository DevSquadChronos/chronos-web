<?php

declare(strict_types = 1);

use App\Http\Controllers\FeaturesController;
use App\Http\Controllers\NotificationsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('/flash', 'features/flash')->name('flash');
    Route::inertia('/tabs', 'features/tabs')->name('tabs');
    Route::inertia('/chart', 'features/chart')->name('chart');
    Route::inertia('/board', 'features/board')->name('board');
    Route::inertia('/csv', 'features/csv')->name('csv');
    Route::get('/pdf', [FeaturesController::class, 'pdf'])->name('pdf');
    Route::get('/pdf/download', [FeaturesController::class, 'downloadPdf'])->name('pdf.download');

    Route::post('/flash', [FeaturesController::class, 'flash'])->name('flash.show');
    Route::get('/infinite-scroll', [FeaturesController::class, 'infiniteScroll'])->name('infinite-scroll');
    Route::post('/csv', [FeaturesController::class, 'importCsv'])->name('csv.import');

    Route::get('/api/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::patch('/api/notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');
    Route::delete('/api/notifications', [NotificationsController::class, 'deleteAll'])->name('notifications.delete-all');
});
