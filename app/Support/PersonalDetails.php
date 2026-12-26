<?php

namespace App\Support;

use App\Models\Profile;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gender, disability (PWD) status and type of impairment. They live on the
 * person's profile, so Users, the Employee Directory, My Profile, the app and
 * the MEAL reports all read the same record.
 */
final class PersonalDetails
{
    public const GENDERS = [
        'female' => 'Female',
        'male' => 'Male',
        'other' => 'Other',
        'prefer_not_to_say' => 'Prefer not to say',
    ];

    public const IMPAIRMENTS = [
        'visual' => 'Visual impairment',
        'hearing' => 'Hearing impairment',
        'physical' => 'Physical disability',
        'intellectual' => 'Intellectual disability',
        'psychosocial' => 'Psychosocial disability',
        'speech' => 'Speech / communication disability',
        'multiple' => 'Multiple disabilities',
        'other' => 'Other',
    ];

    /** Form fields, for the error markers on form tabs. */
    public const FIELDS = ['gender', 'is_pwd', 'disability_types', 'disability_types.*', 'disability_other'];

    /**
     * Profile values from a submitted form. Empty when the form has none of
     * these fields, so other forms never wipe them.
     *
     * @param  bool  $requireType  staff recording someone as PWD must choose the type of impairment
     * @return array<string, mixed>
     */
    public static function validated(Request $request, ?Profile $current = null, bool $requireType = true): array
    {
        if (! $request->hasAny(['gender', 'is_pwd'])) {
            return [];
        }

        // Types saved by the app or before this list existed may be kept.
        $allowed = array_merge(array_keys(self::IMPAIRMENTS), (array) $current?->disability_types);
        $data = $request->validate([
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
            'is_pwd' => ['nullable', 'boolean'],
            'disability_types' => ['nullable', 'array', 'max:20'],
            'disability_types.*' => ['nullable', 'string', Rule::in($allowed)],
            'disability_other' => ['nullable', 'string', 'max:255'],
        ], [], ['disability_types.*' => 'type of impairment', 'disability_other' => 'other impairment']);

        $details = [];
        if ($request->has('gender')) {
            $details['gender'] = $data['gender'] ?? null;
        }
        if (! $request->has('is_pwd')) {
            return $details;
        }

        $isPwd = (bool) ($data['is_pwd'] ?? false);
        $details['is_pwd'] = $isPwd;
        if (! $isPwd) {
            return $details + ['disability_types' => null, 'disability_other' => null];
        }

        $submitted = array_key_exists('disability_types', $data);
        $types = $submitted ? self::cleanTypes($data['disability_types'] ?? []) : self::cleanTypes($current?->disability_types);
        $other = in_array('other', $types, true)
            ? trim((string) ($request->has('disability_other') ? ($data['disability_other'] ?? '') : $current?->disability_other))
            : '';

        // Someone already recorded as PWD without a type can still be edited.
        $alreadyWithoutType = $current?->is_pwd && ! self::cleanTypes($current->disability_types);
        if ($requireType && $types === [] && ! $alreadyWithoutType) {
            throw ValidationException::withMessages(['disability_types' => 'Choose the type of impairment.']);
        }
        if ($requireType && in_array('other', $types, true) && $other === '') {
            throw ValidationException::withMessages(['disability_other' => 'Describe the other impairment.']);
        }

        return $details + ['disability_types' => $types ?: null, 'disability_other' => $other ?: null];
    }

    /**
     * Date of birth from an HR form or My Profile; empty when the form has no such field.
     * Pages show the date itself, never an age.
     *
     * @return array{date_of_birth?: ?string}
     */
    public static function birthDate(Request $request): array
    {
        DateParts::merge($request, 'date_of_birth');
        if (! $request->has('date_of_birth')) {
            return [];
        }

        return ['date_of_birth' => $request->validate(
            ['date_of_birth' => ['nullable', 'date', 'after:1900-01-01', 'before:today']],
            ['date_of_birth.date' => 'Choose a day, month and year that make a real date of birth.']
        )['date_of_birth'] ?? null];
    }

    public static function birthDateLabel(?Profile $profile, string $blank = 'Not recorded'): string
    {
        return $profile?->date_of_birth?->format('d M Y') ?? $blank;
    }

    /** Save the details on the person's profile. The audit trail notes the change without the date of birth or disability details. */
    public static function save(User $user, array $details): void
    {
        if ($details === []) {
            return;
        }

        $old = $user->profile()->first();
        if (! $old && array_filter($details) === []) {
            return;
        }

        $profile = $user->profile()->updateOrCreate(['user_id' => $user->id], $details);
        // Reload on next use, and keep the details out of audit snapshots of the account.
        $user->unsetRelation('profile');

        $changed = collect($details)->keys()->filter(fn ($key) => $old?->{$key} != $profile->{$key});
        if ($changed->isNotEmpty()) {
            app(AuditService::class)->log('users', 'personal_details_updated', $user,
                ['gender' => $old?->gender],
                ['gender' => $profile->gender, 'date_of_birth_changed' => $changed->contains('date_of_birth'), 'disability_details_changed' => $changed->diff(['gender', 'date_of_birth'])->isNotEmpty()]);
        }
    }

    public static function genderLabel(?Profile $profile, string $blank = 'Not recorded'): string
    {
        return $profile?->gender ? (self::GENDERS[$profile->gender] ?? ucfirst($profile->gender)) : $blank;
    }

    /** "Visual impairment, Other (low stamina)"; blank when none are recorded. */
    public static function impairmentsLabel(?Profile $profile): string
    {
        if (! $profile?->is_pwd) {
            return '';
        }

        return collect(self::cleanTypes($profile->disability_types))
            ->map(fn ($type) => (self::IMPAIRMENTS[$type] ?? $type)
                .($type === 'other' && $profile->disability_other ? ' ('.$profile->disability_other.')' : ''))
            ->implode(', ');
    }

    /** Narrow a user query by the gender and PWD filters on a list page. */
    public static function filterUsers($query, Request $request, bool $canSeeDisability)
    {
        $gender = (string) $request->get('gender');
        if ($gender === 'none') {
            $query->whereDoesntHave('profile', fn ($p) => $p->whereNotNull('gender'));
        } elseif (isset(self::GENDERS[$gender])) {
            $query->whereHas('profile', fn ($p) => $p->where('gender', $gender));
        }

        if ($canSeeDisability && in_array($request->get('pwd'), ['yes', 'no'], true)) {
            $request->get('pwd') === 'yes'
                ? $query->whereHas('profile', fn ($p) => $p->where('is_pwd', true))
                : $query->whereDoesntHave('profile', fn ($p) => $p->where('is_pwd', true));
        }

        return $query;
    }

    /** @return array<int, string> */
    private static function cleanTypes(mixed $types): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), (array) $types), fn ($t) => $t !== '')));
    }
}
