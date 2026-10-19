<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\Auth;

use App\Models\SigningKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SigningKey
 */
class SigningKeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key_id' => $this->key_id,
            'key'    => $this->key,
        ];
    }
}
