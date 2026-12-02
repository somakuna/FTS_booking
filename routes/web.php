<?php

use App\Http\Controllers\AppointmentLinkController;
use App\Livewire\Booking\BookingWizard;
use Illuminate\Support\Facades\Route;

// Public booking (docs/05-javni-booking.md).
Route::livewire('/', BookingWizard::class)->name('booking');

// Links from the mails: GET shows, POST changes (CSRF).
Route::middleware('throttle:30,1')->where(['token' => '[0-9a-f]{64}'])->group(function () {
    Route::get('/potvrda/{token}', [AppointmentLinkController::class, 'showVerification'])->name('appointment.verification');
    Route::post('/potvrda/{token}', [AppointmentLinkController::class, 'verify'])->name('appointment.verify');
    Route::get('/termin/{token}', [AppointmentLinkController::class, 'manage'])->name('appointment.manage');
    Route::post('/termin/{token}/potvrdi', [AppointmentLinkController::class, 'confirm'])->name('appointment.confirm');
    Route::post('/termin/{token}/otkazi', [AppointmentLinkController::class, 'cancel'])->name('appointment.cancel');
});
