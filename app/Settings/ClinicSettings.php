<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Public details of the clinic (mails, public pages) and data retention.
 */
class ClinicSettings extends Settings
{
    public string $name;

    public ?string $phone;

    public ?string $email;

    public ?string $website;

    public ?string $privacy_policy_url;

    /** Path on the `public` disk. */
    public ?string $logo_path;

    /** Years after the last activity before a patient is anonymized (docs/07-pacijenti.md). */
    public int $retention_years;

    public static function group(): string
    {
        return 'clinic';
    }
}
