<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('users', [UserController::class, 'index'])->name('users.index');

    Route::get('youtube', [ChannelController::class, 'index'])->name('youtube.index');
    Route::get('youtube/search', [ChannelController::class, 'search'])
        ->middleware('throttle:30,1')
        ->name('youtube.search');
    Route::post('youtube/channels', [ChannelController::class, 'store'])->name('youtube.channels.store');
    Route::delete('youtube/channels/{channel}', [ChannelController::class, 'destroy'])->name('youtube.channels.destroy');
});

require __DIR__.'/settings.php';
