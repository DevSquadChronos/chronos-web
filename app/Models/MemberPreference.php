<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\MemberPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's own desktop-app preferences. One row per member, never per organization.
 *
 * A member without a row has the defaults below; no row is written until a value
 * actually differs from them.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $track_reminder_enabled
 * @property int $track_reminder_first_reminder_minutes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['track_reminder_enabled', 'track_reminder_first_reminder_minutes'])]
class MemberPreference extends Model
{
    /** @use HasFactory<MemberPreferenceFactory> */
    use HasFactory;

    public const DEFAULT_TRACK_REMINDER_ENABLED = true;

    public const DEFAULT_TRACK_REMINDER_FIRST_REMINDER_MINUTES = 2;

    public const MIN_TRACK_REMINDER_FIRST_REMINDER_MINUTES = 1;

    public const MAX_TRACK_REMINDER_FIRST_REMINDER_MINUTES = 120;

    /**
     * The member's saved preferences, or an unsaved instance carrying the defaults.
     */
    public static function forMember(User $user): self
    {
        return $user->preferences ?? self::unsavedDefaultsFor($user);
    }

    public static function unsavedDefaultsFor(User $user): self
    {
        $preference = new self([
            'track_reminder_enabled'                => self::DEFAULT_TRACK_REMINDER_ENABLED,
            'track_reminder_first_reminder_minutes' => self::DEFAULT_TRACK_REMINDER_FIRST_REMINDER_MINUTES,
        ]);
        $preference->user_id = $user->id;
        $preference->syncOriginal();

        return $preference;
    }

    /**
     * The nested shape shared by the preferences endpoints, `/api/auth/me` and the broadcast.
     *
     * @return array{track_reminder: array{enabled: bool, first_reminder_minutes: int}}
     */
    public function toPreferencesArray(): array
    {
        return [
            'track_reminder' => [
                'enabled'                => $this->track_reminder_enabled,
                'first_reminder_minutes' => $this->track_reminder_first_reminder_minutes,
            ],
        ];
    }

    /**
     * @return array{preferences: array{track_reminder: array{enabled: bool, first_reminder_minutes: int}}, updated_at: string|null}
     */
    public function toPayload(): array
    {
        return [
            'preferences' => $this->toPreferencesArray(),
            'updated_at'  => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'track_reminder_enabled'                => 'boolean',
            'track_reminder_first_reminder_minutes' => 'integer',
        ];
    }
}
