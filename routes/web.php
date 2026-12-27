<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('dashboard/refresh', [DashboardController::class, 'refresh'])->name('dashboard.refresh');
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

    Route::get('repos', [RepositoryController::class, 'index'])->name('repos.index');
    Route::get('repos/search', [RepositoryController::class, 'search'])
        ->middleware('throttle:30,1')
        ->name('repos.search');
    Route::post('repos', [RepositoryController::class, 'store'])->name('repos.store');
    Route::get('repos/{repository:name}', [RepositoryController::class, 'show'])
        ->where('repository', '[^/]+/[^/]+')
        ->name('repos.show');
    Route::post('repos/{repository:name}/refresh-data', [RepositoryController::class, 'refreshData'])
        ->where('repository', '[^/]+/[^/]+')
        ->name('repos.refresh-data');
    Route::post('repos/{repository:name}/refresh-releases', [RepositoryController::class, 'refreshReleases'])
        ->where('repository', '[^/]+/[^/]+')
        ->name('repos.refresh-releases');
    Route::delete('repos/{repository:name}', [RepositoryController::class, 'destroy'])
        ->where('repository', '[^/]+/[^/]+')
        ->name('repos.destroy');

    Route::get('feeds', [FeedController::class, 'index'])->name('feeds.index');
    Route::post('feeds', [FeedController::class, 'store'])->name('feeds.store');
    Route::get('feeds/{feed}', [FeedController::class, 'show'])->name('feeds.show');
    Route::post('feeds/{feed}/refresh-data', [FeedController::class, 'refreshData'])->name('feeds.refresh-data');
    Route::post('feeds/{feed}/refresh-items', [FeedController::class, 'refreshItems'])->name('feeds.refresh-items');
    Route::delete('feeds/{feed}', [FeedController::class, 'destroy'])->name('feeds.destroy');
});

require __DIR__.'/settings.php';
