<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Players\DoingController;
use Players\Others\OthersController;
use Players\PlayersController;

// /api/client/servers/{server}/extensions/players. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [PlayersController::class, 'index']);
Route::get('/here', [PlayersController::class, 'here']);
Route::get('/person', [PlayersController::class, 'person']);
Route::get('/live', [PlayersController::class, 'live']);
Route::get('/faces', [PlayersController::class, 'faces']);
Route::get('/history', [PlayersController::class, 'history']);
Route::post('/do', DoingController::class);
Route::get('/record', [OthersController::class, 'record']);
Route::post('/note', [OthersController::class, 'note']);
Route::delete('/note', [OthersController::class, 'forgetNote']);
