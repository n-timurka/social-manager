<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VideoController;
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
    Route::get('youtube/channels/{channel:youtube_id}', [ChannelController::class, 'show'])->name('youtube.channels.show');
    Route::post('youtube/channels/{channel:youtube_id}/refresh-data', [ChannelController::class, 'refreshData'])->name('youtube.channels.refresh-data');
    Route::post('youtube/channels/{channel:youtube_id}/refresh-videos', [ChannelController::class, 'refreshVideos'])->name('youtube.channels.refresh-videos');
    Route::delete('youtube/channels/{channel:youtube_id}', [ChannelController::class, 'destroy'])->name('youtube.channels.destroy');

    Route::get('youtube/videos/{video:youtube_id}', [VideoController::class, 'show'])->name('youtube.videos.show');
});

require __DIR__.'/settings.php';
