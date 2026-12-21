<?php

use App\Apps\CmsproTurn\Controllers\Admin\ConfigController;
use App\Apps\CmsproTurn\Controllers\Admin\DashboardController;
use App\Apps\CmsproTurn\Controllers\Admin\PanelController;
use App\Apps\CmsproTurn\Controllers\Admin\RemotedesktopController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('cmspro.turn.dashboard');
// 设置页约定路径 /admin/{app_id}/settings
Route::get('/settings', [ConfigController::class, 'index'])->name('cmspro.turn.settings');
// 兼容旧地址 /admin/cmspro/turn/config
Route::get('/config', fn () => redirect('/admin/cmspro/turn/settings'))->name('cmspro.turn.config.legacy');
Route::get('/remotedesktop', [RemotedesktopController::class, 'index'])->name('cmspro.turn.remotedesktop');
Route::get('/panel', [PanelController::class, 'panel'])->name('cmspro.turn.panel');