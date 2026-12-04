<?php

use App\Console\Commands\ReencryptData;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\User;
use App\Services\Patients\PatientSearch;
use App\Settings\ClinicSettings;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

describe('patients:purge-expired', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2032-06-15 10:00', 'Europe/Zagreb'));
        $settings = app(ClinicSettings::class);
        $settings->retention_years = 5;
        $settings->save();
    });

    afterEach(fn () => CarbonImmutable::setTestNow());

    it('anonymizes patients inactive longer than the retention period', function () {
        $old = Patient::factory()->create(['first_name' => 'Stari', 'last_activity_at' => '2027-01-10 09:00']);
        $recent = Patient::factory()->create(['first_name' => 'Novi', 'last_activity_at' => '2028-01-10 09:00']);
        $comment = Comment::factory()->create(['commentable_id' => $old->id]);

        $this->artisan('patients:purge-expired')
            ->expectsOutputToContain('Anonimizirano: 1')
            ->assertSuccessful();

        $old->refresh();

        expect($old->isAnonymized())->toBeTrue()
            ->and($old->first_name)->toBeNull()
            ->and($recent->fresh()->isAnonymized())->toBeFalse()
            ->and(Comment::withTrashed()->find($comment->id))->toBeNull()
            ->and(DB::table('blind_indexes')->where('indexable_id', $old->id)->where('indexable_type', $old->getMorphClass())->count())->toBe(0);

        $log = Activity::query()->where('event', 'purge-expired')->sole();
        expect($log->properties['count'])->toBe(1);
    });

    it('keeps a patient with an appointment after the cutoff', function () {
        $patient = Patient::factory()->create(['last_activity_at' => '2026-01-10 09:00']);
        Appointment::factory()->for($patient)->at('2028-03-01 09:00')->create();

        $this->artisan('patients:purge-expired')->assertSuccessful();

        expect($patient->fresh()->isAnonymized())->toBeFalse();
    });

    it('covers merged duplicates and patients without activity date', function () {
        $merged = Patient::factory()->create(['last_activity_at' => '2026-01-10 09:00']);
        $merged->delete();
        $noActivity = Patient::factory()->create(['last_activity_at' => null]);
        DB::table('patients')->where('id', $noActivity->id)->update(['created_at' => '2026-01-10 09:00:00']);

        $this->artisan('patients:purge-expired')->assertSuccessful();

        expect(Patient::withTrashed()->find($merged->id)->isAnonymized())->toBeTrue()
            ->and($noActivity->fresh()->isAnonymized())->toBeTrue();
    });

    it('only counts with --dry-run', function () {
        $patient = Patient::factory()->create(['last_activity_at' => '2026-01-10 09:00']);

        $this->artisan('patients:purge-expired --dry-run')
            ->expectsOutputToContain('Za anonimizaciju: 1')
            ->assertSuccessful();

        expect($patient->fresh()->isAnonymized())->toBeFalse();
    });

    it('is scheduled monthly', function () {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('patients:purge-expired')
            ->assertSuccessful();
    });
});

describe('patients:reindex', function () {
    it('rebuilds missing blind indexes so search works again', function () {
        Patient::factory()->create(['first_name' => 'Ivana', 'last_name' => 'Kovačić']);
        DB::table('blind_indexes')->delete();

        expect(app(PatientSearch::class)->search('kovačić'))->toHaveCount(0);

        $this->artisan('patients:reindex')->assertSuccessful();

        expect(app(PatientSearch::class)->search('kovačić'))->toHaveCount(1);
    });

    it('skips anonymized patients', function () {
        $patient = Patient::factory()->create(['anonymized_at' => now(), 'first_name' => null, 'last_name' => null, 'email' => null, 'phone' => null, 'date_of_birth' => null]);
        $patient->deleteBlindIndexes();

        $this->artisan('patients:reindex')->assertSuccessful();

        expect(DB::table('blind_indexes')->where('indexable_id', $patient->id)->count())->toBe(0);
    });
});

describe('app:reencrypt', function () {
    it('finds every encrypted cast', function () {
        expect(ReencryptData::encryptedColumns())->toMatchArray([
            Appointment::class => ['custom_fields', 'manage_token_encrypted'],
            Comment::class => ['body'],
            MailLog::class => ['recipient_email'],
            User::class => ['app_authentication_secret', 'app_authentication_recovery_codes', 'calendar_feed_token_encrypted'],
        ]);
    });

    it('re-encrypts values from a previous key with the current key', function () {
        $oldKey = config('app.key');
        $comment = Comment::factory()->create(['body' => 'Tajna bilješka']);
        $appointment = Appointment::factory()->create(['custom_fields' => ['alergije' => 'penicilin']]);
        $before = DB::table('comments')->where('id', $comment->id)->value('body');

        // Rotate: new APP_KEY, old one in APP_PREVIOUS_KEYS.
        $newKey = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        config(['app.key' => $newKey, 'app.previous_keys' => [$oldKey]]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->artisan('app:reencrypt')->assertSuccessful();

        $after = DB::table('comments')->where('id', $comment->id)->value('body');
        $onlyNew = new Encrypter(base64_decode(substr($newKey, 7)), config('app.cipher'));

        expect($after)->not->toBe($before)
            ->and($onlyNew->decryptString($after))->toBe('Tajna bilješka')
            ->and(json_decode($onlyNew->decryptString(DB::table('appointments')->where('id', $appointment->id)->value('custom_fields')), true))
            ->toBe(['alergije' => 'penicilin']);
    });

    it('fails without writing when a value cannot be decrypted', function () {
        $comment = Comment::factory()->create();
        DB::table('comments')->where('id', $comment->id)->update(['body' => 'not-encrypted']);

        $this->artisan('app:reencrypt')->assertFailed();

        expect(DB::table('comments')->where('id', $comment->id)->value('body'))->toBe('not-encrypted');
    });
});
