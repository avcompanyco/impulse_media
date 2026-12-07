<?php

use App\Http\Controllers\Admin\AdminChannelScheduleController;
use App\Http\Controllers\Channel\LiveTvController;
use App\Http\Controllers\Short\PublicShortController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 24/7 Linear FAST Channels & Live TV Routes
|--------------------------------------------------------------------------
*/

Route::get('/api/v1/channels', [LiveTvController::class, 'channels'])
    ->name('api.channels.index');

Route::get('/api/v1/channels/{slug}/live-state', [LiveTvController::class, 'liveState'])
    ->name('api.channels.live-state');

Route::get('/api/v1/channels/{slug}/vmap.xml', [LiveTvController::class, 'vmap'])
    ->name('api.channels.vmap');

Route::get('/shorts', PublicShortController::class)
    ->name('public.shorts');

Route::middleware(['auth', 'isAdmin'])
    ->prefix('admin/channels')
    ->group(function (): void {
        Route::get('/schedule', [AdminChannelScheduleController::class, 'index'])
            ->name('admin.channels.schedule');

        Route::post('/schedule/slot', [AdminChannelScheduleController::class, 'storeSlot'])
            ->name('admin.channels.schedule.store');

        Route::delete('/schedule/slot/{schedule}', [AdminChannelScheduleController::class, 'destroySlot'])
            ->name('admin.channels.schedule.destroy');

        Route::put('/{channel}', [AdminChannelScheduleController::class, 'updateChannel'])
            ->name('admin.channels.update');

        Route::post('/{channel}/smart-shuffle', [AdminChannelScheduleController::class, 'smartShuffle'])
            ->name('admin.channels.smart-shuffle');
    });
