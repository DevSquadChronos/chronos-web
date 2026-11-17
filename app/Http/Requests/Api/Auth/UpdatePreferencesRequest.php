<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\Auth;

use App\Models\MemberPreference;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update of the caller's own preferences. Every known key is validated
 * strictly (JSON booleans and integers only) and any key outside the allowlist
 * is rejected instead of being silently dropped.
 */
class UpdatePreferencesRequest extends FormRequest
{
    /**
     * Allowlist of preference groups and the keys each one accepts.
     *
     * @var array<string, list<string>>
     */
    private const array KNOWN_KEYS = [
        'track_reminder' => ['enabled', 'first_reminder_minutes'],
    ];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'track_reminder'                        => ['sometimes', 'array', 'min:1'],
            'track_reminder.enabled'                => ['sometimes', 'required', 'boolean:strict'],
            'track_reminder.first_reminder_minutes' => [
                'sometimes',
                'required',
                'integer:strict',
                'between:' . MemberPreference::MIN_TRACK_REMINDER_FIRST_REMINDER_MINUTES . ',' . MemberPreference::MAX_TRACK_REMINDER_FIRST_REMINDER_MINUTES,
            ],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $payload = $this->all();

                if ($payload === []) {
                    $validator->errors()->add('preferences', 'At least one preference must be provided.');

                    return;
                }

                foreach ($payload as $group => $values) {
                    if (!array_key_exists($group, self::KNOWN_KEYS)) {
                        $validator->errors()->add((string) $group, "The {$group} preference is not supported.");

                        continue;
                    }

                    if (!is_array($values)) {
                        continue;
                    }

                    foreach (array_diff(array_keys($values), self::KNOWN_KEYS[$group]) as $key) {
                        $validator->errors()->add("{$group}.{$key}", "The {$group}.{$key} preference is not supported.");
                    }
                }
            },
        ];
    }
}
