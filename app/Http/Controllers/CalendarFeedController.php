<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Calendar\StaffCalendarFeed;
use Illuminate\Http\Response;

/**
 * GET /kalendar/{token}.ics — calendar subscription of one staff member
 * (docs/06-admin.md → Pretplata na kalendar). Unknown token, disabled link
 * or inactive user: 404, the same for all.
 */
class CalendarFeedController extends Controller
{
    public function __invoke(string $token, StaffCalendarFeed $feed): Response
    {
        $user = User::findByCalendarFeedToken($token);

        abort_if($user === null, 404);

        return response($feed->forUser($user), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="termini.ics"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
