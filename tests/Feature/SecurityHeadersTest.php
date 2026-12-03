<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;

it('sends security headers on the public page', function () {
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy', SecurityHeaders::policy())
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('sends security headers in the admin', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertOk()
        ->assertHeader('Content-Security-Policy', SecurityHeaders::policy());
});

it('keeps the stricter referrer policy of token pages', function () {
    $this->get('/termin/'.str_repeat('a', 64))
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('sends HSTS over HTTPS only', function () {
    $this->get('https://localhost/')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('allows Turnstile and blocks framing by other sites', function () {
    expect(SecurityHeaders::policy())
        ->toContain('https://challenges.cloudflare.com')
        ->toContain("frame-ancestors 'self'")
        ->toContain("object-src 'none'");
});
