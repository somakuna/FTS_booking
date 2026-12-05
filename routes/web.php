<?php

use App\Http\Controllers\AppointmentLinkController;
use App\Http\Controllers\CalendarFeedController;
use App\Livewire\Booking\BookingWizard;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public booking (docs/05-javni-booking.md).
Route::livewire('/', BookingWizard::class)->name('booking');

// Links from the mails: GET shows, POST changes (CSRF).
Route::middleware('throttle:30,1')->where(['token' => '[0-9a-f]{64}'])->group(function () {
    Route::get('/potvrda/{token}', [AppointmentLinkController::class, 'showVerification'])->name('appointment.verification');
    Route::post('/potvrda/{token}', [AppointmentLinkController::class, 'verify'])->name('appointment.verify');
    Route::get('/termin/{token}', [AppointmentLinkController::class, 'manage'])->name('appointment.manage');
    Route::get('/termin/{token}/kalendar.ics', [AppointmentLinkController::class, 'calendar'])->name('appointment.calendar');
    Route::post('/termin/{token}/potvrdi', [AppointmentLinkController::class, 'confirm'])->name('appointment.confirm');
    Route::post('/termin/{token}/otkazi', [AppointmentLinkController::class, 'cancel'])->name('appointment.cancel');
});

// Calendar subscription for staff phones (docs/06-admin.md → Pretplata na
// kalendar). Fetched by Google/Apple servers: no session, no cookies.
Route::get('/kalendar/{token}.ics', CalendarFeedController::class)
    ->where('token', '[0-9a-f]{64}')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, EncryptCookies::class, AddQueuedCookiesToResponse::class])
    ->name('calendar.feed');
