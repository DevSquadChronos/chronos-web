<?php

declare(strict_types = 1);

namespace App\Actions\Preferences;

use App\Events\MemberPreferencesChanged;
use App\Models\MemberPreference;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class UpdateMemberPreferences
{
    /**
     * Merge the validated partial update into the member's preferences.
     *
     * Nothing is written, and nothing is broadcast, when no value actually changes.
     * That includes a member without a row who sends only values equal to the defaults.
     *
     * @param array<string, array<string, bool|int>> $validated
     */
    public function handle(User $user, array $validated): MemberPreference
    {
        $columns    = $this->columnsFrom($validated);
        $preference = MemberPreference::forMember($user)->fill($columns);

        if (!$preference->isDirty()) {
            return $preference;
        }

        try {
            $preference->save();
        } catch (UniqueConstraintViolationException) {
            // A concurrent first write created the row; merge onto it. Last write wins.
            $user->unsetRelation('preferences');
            $preference = MemberPreference::forMember($user->refresh())->fill($columns);

            if (!$preference->isDirty()) {
                return $preference;
            }

            $preference->save();
        }

        $user->setRelation('preferences', $preference);

        MemberPreferencesChanged::dispatch($user->id, $preference->toPayload());

        return $preference;
    }

    /**
     * @param array<string, array<string, bool|int>> $validated
     * @return array<string, bool|int>
     */
    private function columnsFrom(array $validated): array
    {
        $columns = [];

        foreach ($validated as $group => $values) {
            foreach ($values as $key => $value) {
                $columns["{$group}_{$key}"] = $value;
            }
        }

        return $columns;
    }
}
