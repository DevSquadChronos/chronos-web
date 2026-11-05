<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\GitRemoteAction;
use Carbon\CarbonImmutable;
use Database\Factories\GitRemoteEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $client_event_id
 * @property GitRemoteAction $action
 * @property string $repository_path
 * @property string $remote_name
 * @property string $url
 * @property string|null $previous_url
 * @property CarbonImmutable $occurred_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'client_event_id',
    'action',
    'repository_path',
    'remote_name',
    'url',
    'previous_url',
    'occurred_at',
])]
class GitRemoteEvent extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<GitRemoteEventFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<GitRemoteEvent> $query */
    #[Scope]
    protected function forMember(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)
            ->latest('occurred_at')
            ->latest('id');
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'action'      => GitRemoteAction::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
