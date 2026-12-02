<?php

namespace App\Services\Patients;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Search over encrypted patients (docs/07-pacijenti.md → Pretraga).
 *
 * Blind indexes give candidates (with intentional false positives); every
 * candidate is decrypted and checked before it is returned.
 */
final class PatientSearch
{
    public const MIN_TOKEN_LENGTH = 3;

    /** Upper bound on decrypted candidates per query. */
    private const CANDIDATE_LIMIT = 2000;

    /**
     * @return Collection<int, Patient> sorted by last name, first name
     */
    public function search(string $query, int $limit = 50): Collection
    {
        $query = trim($query);

        $results = match (self::kind($query)) {
            'email' => $this->byEmail($query),
            'phone' => $this->byPhone($query),
            'dob' => $this->byDateOfBirth($query),
            'name' => $this->byName($query),
            default => collect(),
        };

        return $results
            ->sortBy(fn (Patient $p) => NameNormalizer::normalize($p->last_name).' '.NameNormalizer::normalize($p->first_name))
            ->take($limit)
            ->values();
    }

    /**
     * @return list<int>
     */
    public function ids(string $query, int $limit = 50): array
    {
        return $this->search($query, $limit)->pluck('id')->all();
    }

    /**
     * email | phone | dob | name | empty ("empty" also when no name token has 3 letters).
     */
    public static function kind(string $query): string
    {
        $query = trim($query);

        if ($query === '') {
            return 'empty';
        }

        if (str_contains($query, '@')) {
            return 'email';
        }

        if (Patient::parseDate($query) !== null) {
            return 'dob';
        }

        if (! preg_match('/\p{L}/u', $query) && strlen(PhoneNormalizer::normalize($query)) >= 6) {
            return 'phone';
        }

        return self::nameTokens($query) === [] ? 'empty' : 'name';
    }

    /**
     * Name tokens of at least 3 characters; shorter ones are ignored.
     *
     * @return list<string>
     */
    public static function nameTokens(string $query): array
    {
        return array_values(array_unique(array_filter(
            NameNormalizer::words($query),
            fn (string $token) => mb_strlen($token) >= self::MIN_TOKEN_LENGTH,
        )));
    }

    /**
     * @return Collection<int, Patient>
     */
    private function byName(string $query): Collection
    {
        $tokens = self::nameTokens($query);

        $candidates = $this->base();

        foreach ($tokens as $token) {
            $candidates->where(fn (Builder $q) => $q
                ->whereBlind('first_name', 'first_name_prefix_idx', $token)
                ->orWhereBlind('last_name', 'last_name_prefix_idx', $token));
        }

        return $candidates->limit(self::CANDIDATE_LIMIT)->get()->filter(function (Patient $patient) use ($tokens) {
            $words = [...NameNormalizer::words($patient->first_name), ...NameNormalizer::words($patient->last_name)];

            foreach ($tokens as $token) {
                $matches = false;

                foreach ($words as $word) {
                    if (str_starts_with($word, $token)) {
                        $matches = true;
                        break;
                    }
                }

                if (! $matches) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * @return Collection<int, Patient>
     */
    private function byEmail(string $query): Collection
    {
        $email = mb_strtolower($query);

        return $this->base()->whereBlind('email', 'email_idx', $query)->limit(self::CANDIDATE_LIMIT)->get()
            ->filter(fn (Patient $p) => mb_strtolower(trim((string) $p->email)) === $email);
    }

    /**
     * @return Collection<int, Patient>
     */
    private function byPhone(string $query): Collection
    {
        $phone = PhoneNormalizer::normalize($query);

        return $this->base()->whereBlind('phone', 'phone_idx', $query)->limit(self::CANDIDATE_LIMIT)->get()
            ->filter(fn (Patient $p) => PhoneNormalizer::normalize($p->phone) === $phone);
    }

    /**
     * @return Collection<int, Patient>
     */
    private function byDateOfBirth(string $query): Collection
    {
        $date = (string) Patient::parseDate($query);

        return $this->base()->whereBlind('date_of_birth', 'dob_idx', $date)->limit(self::CANDIDATE_LIMIT)->get()
            ->filter(fn (Patient $p) => $p->date_of_birth === $date);
    }

    /**
     * @return Builder<Patient>
     */
    private function base(): Builder
    {
        return Patient::query()->whereNull('merged_into_id')->whereNull('anonymized_at');
    }
}
