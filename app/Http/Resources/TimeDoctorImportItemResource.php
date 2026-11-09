<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\TimeDoctorImportItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeDoctorImportItem
 */
class TimeDoctorImportItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'entity'      => $this->entity->value,
            'outcome'     => $this->outcome->value,
            'externalId'  => $this->external_id,
            'reason'      => $this->reason,
            'name'        => $this->contextValue('name'),
            'email'       => $this->contextValue('email'),
            'startedAt'   => $this->contextValue('started_at'),
            'projectName' => $this->contextValue('project_name'),
            'taskName'    => $this->contextValue('task_name'),
            'startsOn'    => $this->contextValue('starts_on'),
            'endsOn'      => $this->contextValue('ends_on'),
        ];
    }

    private function contextValue(string $key): ?string
    {
        $value = $this->context[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
