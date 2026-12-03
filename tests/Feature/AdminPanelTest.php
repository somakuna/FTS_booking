<?php

use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Support\Colors\Color;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('shows the login page in Croatian', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Prijavi se');
});

it('lets an active user into the panel', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertOk();
});

it('denies the panel to an inactive user', function () {
    $this->actingAs(User::factory()->inactive()->create())
        ->get('/admin')
        ->assertForbidden();
});

it('logs in an active user', function () {
    $user = User::factory()->create(['password' => 'tajna-lozinka-123']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'tajna-lozinka-123'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('rejects login for an inactive user', function () {
    $user = User::factory()->inactive()->create(['password' => 'tajna-lozinka-123']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'tajna-lozinka-123'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
});

it('stores the MFA secret encrypted', function () {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $raw = DB::table('users')->where('id', $user->id)->value('app_authentication_secret');

    expect($raw)->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP');
});

it('offers light and dark theme with an emerald primary colour (user request 03.12.2026.)', function () {
    $panel = Filament\Facades\Filament::getPanel('admin');

    expect($panel->hasDarkMode())->toBeTrue()
        ->and($panel->hasDarkModeForced())->toBeFalse()
        ->and($panel->getColors()['primary'])->toBe(Color::Emerald);
});

it('orders the settings menu by how often it is used (user request 03.12.2026.)', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['Raspored', 'Neradni dani i iznimke', 'Osoblje', 'Mail log', 'Usluge', 'Lokacije', 'Predlošci mailova', 'Tagovi', 'Dodatna polja', 'Opće postavke']);
});
