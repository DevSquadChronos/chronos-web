<?php

declare(strict_types = 1);

namespace App\Models;

use App\Models\Traits\UsesCentralConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property string $role
 * @property ?CarbonImmutable $deactivated_at
 * @property ?CarbonImmutable $get_started_dismissed_at
 */
class OrganizationUser extends Pivot implements AuditableContract
{
    use Auditable;
    use UsesCentralConnection;

    #[\Override]
    public $incrementing = true;

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function deactivate(): void
    {
        if ($this->isDeactivated()) {
            return;
        }

        $this->deactivated_at = now();
        $this->save();
    }

    public function reactivate(): void
    {
        if (!$this->isDeactivated()) {
            return;
        }

        $this->deactivated_at = null;
        $this->save();
    }

    public function hasDismissedGetStarted(): bool
    {
        return $this->get_started_dismissed_at !== null;
    }

    public function dismissGetStarted(): void
    {
        if ($this->hasDismissedGetStarted()) {
            return;
        }

        $this->get_started_dismissed_at = now();
        $this->save();
    }

    protected function casts(): array
    {
        return [
            'deactivated_at'           => 'datetime',
            'get_started_dismissed_at' => 'datetime',
        ];
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function forMember(Builder $query, Organization $organization, User $user): void
    {
        $query
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id);
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function deactivated(Builder $query): void
    {
        $query->whereNotNull('deactivated_at');
    }
}
