<?php

use App\Models\Patient;
use App\Models\User;
use App\Services\Patients\DuplicateFinder;
use App\Services\Patients\NameNormalizer;
use App\Services\Patients\PatientSearch;
use App\Services\Patients\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

function patient(array $attributes = []): Patient
{
    return Patient::factory()->create($attributes);
}

function search(string $q): array
{
    return app(PatientSearch::class)->search($q)->map(fn (Patient $p) => $p->first_name.' '.$p->last_name)->all();
}

describe('normalization', function () {
    it('normalizes names', function (string $input, string $expected) {
        expect(NameNormalizer::normalize($input))->toBe($expected);
    })->with([
        ['Kovačić', 'kovacic'],
        ['Đurđević', 'durdevic'],
        ['  ŠIMIĆ   Žarko ', 'simic zarko'],
        ['Ćosić', 'cosic'],
        ['Müller', 'muller'],
    ]);

    it('normalizes phones', function (string $input, string $expected) {
        expect(PhoneNormalizer::normalize($input))->toBe($expected);
    })->with([
        ['091 234 5678', '385912345678'],
        ['+385 91 234-5678', '385912345678'],
        ['00385912345678', '385912345678'],
        ['(01) 4567 890', '38514567890'],
    ]);
});

describe('encryption', function () {
    it('stores PII encrypted and reads it back', function () {
        $p = patient(['first_name' => 'Ivana', 'last_name' => 'Kovačić', 'email' => 'ivana@example.com', 'phone' => '091 234 5678', 'date_of_birth' => '3.4.1960.']);

        $raw = (array) DB::table('patients')->where('id', $p->id)->first();

        foreach (['Ivana', 'Kovačić', 'ivana@example.com', '091 234 5678', '1960-04-03'] as $plain) {
            expect(implode('|', array_map('strval', $raw)))->not->toContain($plain);
        }

        $fresh = Patient::find($p->id);

        expect($fresh->first_name)->toBe('Ivana')
            ->and($fresh->last_name)->toBe('Kovačić')
            ->and($fresh->date_of_birth)->toBe('1960-04-03')
            ->and($fresh->full_name)->toBe('Kovačić Ivana');
    });

    it('creates blind indexes', function () {
        $p = patient();

        expect(DB::table('blind_indexes')->where('indexable_id', $p->id)->pluck('name')->sort()->values()->all())->toBe([
            'dob_idx', 'email_idx', 'first_name_idx', 'first_name_prefix_idx', 'last_name_idx', 'last_name_prefix_idx', 'phone_idx',
        ]);
    });

    it('keeps blind indexes in sync on update', function () {
        $p = patient(['last_name' => 'Horvat']);
        $p->update(['last_name' => 'Babić']);

        expect(search('horvat'))->toBe([])
            ->and(search('babić'))->toHaveCount(1);
    });

    it('allows empty optional fields', function () {
        $p = Patient::create(['first_name' => 'Ana', 'last_name' => 'Anić', 'phone' => '0911111111', 'privacy_consent_at' => now()]);

        expect(Patient::find($p->id)->email)->toBeNull();
    });
});

describe('search', function () {
    beforeEach(function () {
        patient(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'marko@example.com', 'phone' => '091 111 2222', 'date_of_birth' => '1970-05-01']);
        patient(['first_name' => 'Marija', 'last_name' => 'Kovačić', 'email' => 'marija@example.com', 'phone' => '098 333 4444', 'date_of_birth' => '1985-12-24']);
        patient(['first_name' => 'Ivan', 'last_name' => 'Đurđević', 'email' => 'ivan@example.com', 'phone' => '099 555 6666', 'date_of_birth' => '1990-01-15']);
        patient(['first_name' => 'Ana', 'last_name' => 'Marić', 'email' => 'ana@example.com', 'phone' => '095 777 8888', 'date_of_birth' => '1955-07-07']);
    });

    it('finds by name prefix in first or last name', function () {
        expect(search('mar'))->toBe(['Marko Horvat', 'Marija Kovačić', 'Ana Marić']);
    });

    it('matches tokens in any order', function () {
        expect(search('marko horvat'))->toBe(['Marko Horvat'])
            ->and(search('horvat marko'))->toBe(['Marko Horvat'])
            ->and(search('Hor Mar'))->toBe(['Marko Horvat']);
    });

    it('ignores diacritics but keeps đ → d', function () {
        expect(search('kovacic'))->toBe(['Marija Kovačić'])
            ->and(search('KOVAČ'))->toBe(['Marija Kovačić'])
            ->and(search('durdevic'))->toBe(['Ivan Đurđević'])
            ->and(search('đur'))->toBe(['Ivan Đurđević'])
            ->and(search('djurdjevic'))->toBe([]);
    });

    it('needs a prefix, not a substring', function () {
        expect(search('rvat'))->toBe([]);
    });

    it('ignores tokens shorter than 3 characters', function () {
        expect(search('ma'))->toBe([])
            ->and(PatientSearch::kind('ma'))->toBe('empty')
            ->and(search('ma horvat'))->toBe(['Marko Horvat']);
    });

    it('finds by phone in any format', function (string $q) {
        expect(search($q))->toBe(['Marko Horvat']);
    })->with(['091 111 2222', '+385911112222', '00385 91 111 2222', '0911112222']);

    it('finds by email case-insensitively', function () {
        expect(search('MARIJA@example.com'))->toBe(['Marija Kovačić']);
    });

    it('finds by date of birth', function (string $q) {
        expect(search($q))->toBe(['Ivan Đurđević']);
    })->with(['15.1.1990', '15.01.1990.', '1990-01-15']);

    it('filters false positives of the short blind index', function () {
        // Prefix index is 12 bits: collisions are likely among many patients,
        // but results must always be real prefix matches.
        Patient::factory()->count(30)->create();

        foreach (app(PatientSearch::class)->search('mar') as $p) {
            $words = [...NameNormalizer::words($p->first_name), ...NameNormalizer::words($p->last_name)];
            expect(collect($words)->contains(fn ($w) => str_starts_with($w, 'mar')))->toBeTrue();
        }
    });

    it('excludes merged and anonymized patients', function () {
        $marko = app(PatientSearch::class)->search('horvat')->first();
        $marko->forceFill(['merged_into_id' => Patient::factory()->create(['last_name' => 'Babić'])->id])->save(); // fixed name: a random one can be Horvat

        expect(search('horvat'))->toBe([]);
    });
});

describe('duplicates', function () {
    it('finds pairs by phone, email or name with date of birth', function () {
        $a = patient(['first_name' => 'Ana', 'last_name' => 'Anić', 'phone' => '091 000 0001', 'email' => 'a1@example.com', 'date_of_birth' => '1960-01-01']);
        $b = patient(['first_name' => 'Ana', 'last_name' => 'Anic', 'phone' => '+385 91 000 0002', 'email' => 'a2@example.com', 'date_of_birth' => '1960-01-01']);
        $c = patient(['phone' => '+385910000001', 'email' => 'c@example.com']);
        $d = patient(['email' => 'A2@example.com ']);
        patient(['first_name' => 'Ana', 'last_name' => 'Anić', 'date_of_birth' => '1961-01-01']);

        $pairs = app(DuplicateFinder::class)->pairs()
            ->map(fn ($p) => [$p['patient']->id, $p['other']->id, $p['reasons']])
            ->sortBy(fn ($p) => $p[0].'-'.$p[1])->values()->all();

        expect($pairs)->toBe([
            [$a->id, $b->id, ['name_dob']],
            [$a->id, $c->id, ['phone']],
            [$b->id, $d->id, ['email']],
        ]);
    });

    it('hides pairs marked as not duplicates', function () {
        $a = patient(['phone' => '091 000 0001']);
        $b = patient(['phone' => '091 000 0001']);

        app(DuplicateFinder::class)->markNotDuplicate($b, $a);
        app(DuplicateFinder::class)->markNotDuplicate($a, $b); // idempotent

        expect(app(DuplicateFinder::class)->pairs())->toBeEmpty();
    });

    it('suggests existing patients for new data', function () {
        $existing = patient(['first_name' => 'Petar', 'last_name' => 'Perić', 'date_of_birth' => '1950-02-02', 'phone' => '091 999 9999']);

        $finder = app(DuplicateFinder::class);

        expect($finder->similarTo(['first_name' => 'petar', 'last_name' => 'PERIC', 'date_of_birth' => '2.2.1950'])->pluck('id')->all())->toBe([$existing->id])
            ->and($finder->similarTo(['phone' => '+385919999999'])->pluck('id')->all())->toBe([$existing->id])
            ->and($finder->similarTo(['first_name' => 'Petar', 'last_name' => 'Perić']))->toBeEmpty()
            ->and($finder->similarTo(['phone' => '+385919999999'], exceptId: $existing->id))->toBeEmpty();
    });
});

describe('activity log', function () {
    it('logs only the names of changed PII fields', function () {
        $p = patient(['first_name' => 'Tajno', 'last_name' => 'Prezimić', 'email' => 'tajno@example.com']);
        $p->update(['last_name' => 'Novoprezimić', 'last_activity_at' => now()->addDay()]);

        $logs = Activity::query()->forSubject($p)->get();
        $json = $logs->pluck('attribute_changes')->toJson(JSON_UNESCAPED_UNICODE);
        $update = $logs->firstWhere('event', 'updated');

        expect($json)->not->toContain('Tajno')
            ->and($json)->not->toContain('Prezimić')
            ->and($json)->not->toContain('tajno@example.com')
            ->and($json)->not->toContain('Novoprezimić')
            ->and(array_keys($update->attribute_changes['attributes']))->toEqualCanonicalizing(['last_name', 'last_activity_at'])
            ->and($update->attribute_changes['attributes']['last_name'])->toBe(Patient::REDACTED);
    });

    it('keeps comment bodies encrypted and out of the log', function () {
        $this->actingAs($author = User::factory()->create());
        $comment = patient()->comments()->create(['body' => 'Alergija na penicilin']);

        expect(DB::table('comments')->where('id', $comment->id)->value('body'))->not->toContain('penicilin')
            ->and($comment->fresh()->body)->toBe('Alergija na penicilin')
            ->and($comment->user_id)->toBe($author->id)
            ->and($comment->isEditableBy($author))->toBeTrue()
            ->and($comment->isEditableBy(User::factory()->create()))->toBeFalse()
            ->and(Activity::query()->forSubject($comment)->get()->toJson())->not->toContain('penicilin');
    });
});

it('uses the slow blind index hash outside tests', function () {
    $config = require base_path('config/booking.php');

    putenv('BLIND_INDEX_FAST');
    unset($_ENV['BLIND_INDEX_FAST'], $_SERVER['BLIND_INDEX_FAST']);
    $production = require base_path('config/booking.php');

    putenv('BLIND_INDEX_FAST=true');
    $_ENV['BLIND_INDEX_FAST'] = $_SERVER['BLIND_INDEX_FAST'] = 'true';

    expect($config['fast_blind_index'])->toBeTrue()
        ->and($production['fast_blind_index'])->toBeFalse();
});
