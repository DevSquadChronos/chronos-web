<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\MonitoringSetting;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleMonitoringResource extends JsonResource
{
    public function __construct(
        Role $resource,
        private readonly ResolveMonitoringSettings $resolver = new ResolveMonitoringSettings(),
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;

        $resolver  = $this->resolver;
        $effective = $resolver->handle($role);
        $inherited = $resolver->handle();
        $override  = $resolver->overrideForRole($role);

        return [
            'id'        => $role->id,
            'name'      => $role->label(),
            'effective' => MonitoringSetting::layeredPayload($effective),
            'overrides' => MonitoringSetting::overridesPayload($override),
            'inherited' => MonitoringSetting::layeredPayload($inherited),
        ];
    }
}
