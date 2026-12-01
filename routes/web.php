<?php

use App\Http\Controllers\MediaController;
use App\Http\Controllers\ServiceWorkerController;
use App\Http\Controllers\SetSyncController;
use App\Http\Controllers\StravaController;
use App\Http\Controllers\StravaWebhookController;
use App\Livewire;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/sw.js', ServiceWorkerController::class)->name('service-worker');

// Strava push subscription (public; events are confirmed with Strava before they change anything).
Route::get('/strava/webhook', [StravaWebhookController::class, 'verify'])->name('strava.webhook.verify');
Route::post('/strava/webhook', [StravaWebhookController::class, 'handle'])->middleware('throttle:120,1')->name('strava.webhook');

Route::livewire('/login', Livewire\Auth\Login::class)->middleware('guest')->name('login');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::livewire('/', Livewire\Dashboard::class)->name('dashboard');
    Route::livewire('/today/{date?}', Livewire\Today::class)->name('today');
    Route::livewire('/train', Livewire\Tracker::class)->name('train');
    Route::livewire('/strength-test', Livewire\StrengthTestPage::class)->name('strength-test');
    Route::livewire('/exercises', Livewire\ExerciseLibrary::class)->name('exercises');
    Route::livewire('/exercises/{slug}', Livewire\ExerciseShow::class)->name('exercises.show');
    Route::livewire('/photos', Livewire\ProgressPhotos::class)->name('photos');
    Route::livewire('/scans', Livewire\BodyScans::class)->name('scans');
    Route::livewire('/physique', Livewire\Physique::class)->name('physique');
    Route::livewire('/progress', Livewire\Stats::class)->name('progress');
    Route::livewire('/program', Livewire\Program::class)->name('program');
    Route::livewire('/gyms', Livewire\Gyms::class)->name('gyms');
    Route::livewire('/log', Livewire\DailyLogPage::class)->name('log');
    Route::livewire('/history', Livewire\History::class)->name('history');
    Route::livewire('/history/{session}', Livewire\SessionDetail::class)->name('history.show');
    Route::livewire('/settings', Livewire\Settings::class)->name('settings');
    Route::livewire('/more', Livewire\More::class)->name('more');

    Route::get('/media/photos/{photo}', [MediaController::class, 'photo'])->name('media.photo');
    Route::get('/media/scans/{scan}/{index}', [MediaController::class, 'scan'])->name('media.scan');

    Route::post('/sync/sets', SetSyncController::class)->name('sync.sets');

    Route::get('/strava/connect', [StravaController::class, 'connect'])->name('strava.connect');
    Route::get('/strava/callback', [StravaController::class, 'callback'])->name('strava.callback');
});
