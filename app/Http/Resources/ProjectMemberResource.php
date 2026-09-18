<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @mixin User
 */
class ProjectMemberResource extends JsonResource
{
    /** @param Collection<string, Role> $roles */
    public function __construct(User $resource, private readonly ?string $joinedAt, private readonly Collection $roles)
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
            'role'     => $this->roles->get($this->pivot->role)?->label() ?? $this->pivot->role,
        ];
    }

    /**
     * @param  Collection<string, Role>  $roles
     * @return array<string, mixed>
     */
    public static function forUser(User $user, ?string $joinedAt, Collection $roles): array
    {
        return new self($user, $joinedAt, $roles)->resolve();
    }
}
