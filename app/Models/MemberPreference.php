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
 * A member's own preferences, for the desktop app and for email. One row per member,
 * never per organization.
 *
 * A member without a row has the defaults below; no row is written until a value
 * actually differs from them.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $track_reminder_enabled
 * @property int $track_reminder_first_reminder_minutes
 * @property bool $weekly_team_summary_enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'track_reminder_enabled', 'track_reminder_first_reminder_minutes', 'weekly_team_summary_enabled'])]
class MemberPreference extends Model
{
    /** @use HasFactory<MemberPreferenceFactory> */
    use HasFactory;

    /**
     * Defaults for a member without a saved row (kept in sync with the migration).
     *
     * @var array<string, bool|int>
     */
    protected $attributes = [
        'track_reminder_enabled'                => false,
        'track_reminder_first_reminder_minutes' => 2,
        'weekly_team_summary_enabled'           => true,
    ];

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
            'weekly_team_summary_enabled'           => 'boolean',
        ];
    }
}
