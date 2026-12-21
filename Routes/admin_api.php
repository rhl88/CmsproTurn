<?php

use App\Apps\CmsproTurn\Controllers\Admin\ConfigController;
use App\Apps\CmsproTurn\Controllers\Admin\DashboardController;
use App\Apps\CmsproTurn\Controllers\Admin\RemotedesktopController;
use Illuminate\Support\Facades\Route;

Route::get('/overview', [DashboardController::class, 'apiOverview']);
Route::post('/extension/install', [DashboardController::class, 'apiInstall']);
Route::post('/extension/start', [DashboardController::class, 'apiStart']);
Route::post('/extension/stop', [DashboardController::class, 'apiStop']);
Route::post('/extension/restart', [DashboardController::class, 'apiRestart']);

Route::get('/config', [ConfigController::class, 'apiShow']);
Route::put('/config', [ConfigController::class, 'apiSave']);

Route::get('/remotedesktop/status', [RemotedesktopController::class, 'apiStatus']);
Route::get('/remotedesktop/node-info', [RemotedesktopController::class, 'apiNodeInfo']);
Route::post('/remotedesktop/sync', [RemotedesktopController::class, 'apiSync']);