<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\JiraConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JiraConnection
 */
class JiraConnectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'site'          => $this->site,
            'connectedBy'   => $this->connectedBy?->name,
            'connectedAt'   => $this->created_at?->toIso8601ZuluString(),
            'lastSyncedAt'  => $this->last_synced_at?->toIso8601ZuluString(),
            'syncStatus'    => $this->sync_status->value,
            'lastSyncError' => $this->last_sync_error,
        ];
    }
}
