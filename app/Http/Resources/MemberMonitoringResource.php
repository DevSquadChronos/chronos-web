<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\MonitoringSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MemberMonitoringResource extends JsonResource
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

        $resolver         = $this->resolver;
        $effective        = $resolver->handle($this->role, $member);
        $sources          = $resolver->sources($this->role, $member);
        $inheritedSources = $resolver->sources($this->role);
        $inherited        = $resolver->handle($this->role);
        $override         = $resolver->overrideForUser($member);

        return [
            'effective'     => MonitoringSetting::layeredPayload($effective),
            'overrides'     => MonitoringSetting::overridesPayload($override),
            'sources'       => MonitoringSetting::toPayload($sources),
            'inheritedFrom' => MonitoringSetting::toPayload($inheritedSources),
            'inherited'     => MonitoringSetting::layeredPayload($inherited),
        ];
    }
}
