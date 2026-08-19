<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin User
 */
class ProjectMemberResource extends JsonResource
{
    public function __construct(User $resource, private readonly ?string $joinedAt)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'name'     => $this->name,
            'email'    => $this->email,
            'avatar'   => $this->avatar,
            'joinedAt' => $this->joinedAt !== null ? Carbon::parse($this->joinedAt)->toFormattedDateString() : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function forUser(User $user, ?string $joinedAt): array
    {
        return new self($user, $joinedAt)->resolve();
    }
}
