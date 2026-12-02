<?php

namespace App\Enums;

/**
 * Who triggers a status change (docs/09-statusi.md, column "Tko").
 */
enum Actor: string
{
    case Patient = 'patient'; // via the e-mail link
    case Clinic = 'clinic';   // staff in the admin
    case System = 'system';   // scheduled jobs
}
