<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MonitoringMemberResource extends JsonResource
{
    public function __construct(
        User $resource,
        private readonly ?Role $role,
        private readonly ResolveMonitoringSettings $resolver = new ResolveMonitoringSettings(),
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $member */
        $member = $this->resource;

        return [
            'id'       => $member->id,
            'name'     => $member->name,
            'avatar'   => $member->avatar,
            'email'    => $member->email,
            'roleName' => $this->role?->label(),
            ...new MemberMonitoringResource($member, $this->role, $this->resolver)->resolve(),
        ];
    }
}
