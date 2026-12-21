<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\AlertsBuilder;
use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Enums\Language;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property ?array<string, string> $name_translations
 * @property AlertType $type
 * @property ?string $every_hours
 * @property ?array<int, int> $thresholds
 * @property ?int $idle_percent
 * @property ?string $idle_after_hours
 * @property array<int, int> $project_ids
 * @property AlertAudience $audience
 * @property array<int, int> $role_ids
 * @property array<int, int> $member_ids
 * @property Collection<int, AlertRecipient> $recipients
 * @property string $message
 * @property ?array<string, string> $message_translations
 * @property bool $active
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'name',
    'name_translations',
    'type',
    'every_hours',
    'thresholds',
    'idle_percent',
    'idle_after_hours',
    'project_ids',
    'audience',
    'role_ids',
    'member_ids',
    'recipients',
    'message',
    'message_translations',
    'active',
])]
class Alert extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<AlertFactory> */
    use HasFactory;

    /**
     * Columns reset when the alert's type or audience leaves them unused.
     *
     * @var array<string, mixed>
     */
    public const array CLEARED_TRIGGER_AND_AUDIENCE = [
        'every_hours'      => null,
        'thresholds'       => null,
        'idle_percent'     => null,
        'idle_after_hours' => null,
        'role_ids'         => [],
        'member_ids'       => [],
    ];

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'project_ids' => '[]',
        'audience'    => 'everyone',
        'role_ids'    => '[]',
        'member_ids'  => '[]',
        'recipients'  => '["member"]',
        'active'      => true,
    ];

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): AlertsBuilder
    {
        return new AlertsBuilder($query);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type'                 => AlertType::class,
            'every_hours'          => 'decimal:1',
            'thresholds'           => 'array',
            'idle_percent'         => 'integer',
            'idle_after_hours'     => 'decimal:1',
            'project_ids'          => 'array',
            'audience'             => AlertAudience::class,
            'role_ids'             => 'array',
            'member_ids'           => 'array',
            'recipients'           => AsEnumCollection::of(AlertRecipient::class),
            'active'               => 'boolean',
            'name_translations'    => 'array',
            'message_translations' => 'array',
        ];
    }

    /** The alert name in the language, or the default name when that language has no variant. */
    public function nameFor(Language $language): string
    {
        return $this->variant($this->name_translations, $language) ?? $this->name;
    }

    /** The alert message in the language, or the default message when that language has no variant. */
    public function messageFor(Language $language): string
    {
        return $this->variant($this->message_translations, $language) ?? $this->message;
    }

    /** @param ?array<string, mixed> $translations */
    private function variant(?array $translations, Language $language): ?string
    {
        $text = $translations[$language->value] ?? null;

        return is_string($text) && trim($text) !== '' ? trim($text) : null;
    }

    /** @param Builder<Alert> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('active', true);
    }

    /** @param Builder<Alert> $query */
    #[Scope]
    protected function paused(Builder $query): void
    {
        $query->where('active', false);
    }

    /** @param Builder<Alert> $query */
    #[Scope]
    protected function search(Builder $query, Stringable | string | null $search): void
    {
        $query->when(
            $search,
            fn(Builder $query, Stringable | string $search) => $query
                ->whereAny(['name', 'message'], 'like', '%' . $search . '%')
        );
    }
}
