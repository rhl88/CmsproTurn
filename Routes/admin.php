<?php

use App\Apps\CmsproTurn\Controllers\Admin\ConfigController;
use App\Apps\CmsproTurn\Controllers\Admin\DashboardController;
use App\Apps\CmsproTurn\Controllers\Admin\PanelController;
use App\Apps\CmsproTurn\Controllers\Admin\RemotedesktopController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('cmspro.turn.dashboard');
Route::get('/config', [ConfigController::class, 'index'])->name('cmspro.turn.config');
Route::get('/remotedesktop', [RemotedesktopController::class, 'index'])->name('cmspro.turn.remotedesktop');
Route::get('/panel', [PanelController::class, 'panel'])->name('cmspro.turn.panel');