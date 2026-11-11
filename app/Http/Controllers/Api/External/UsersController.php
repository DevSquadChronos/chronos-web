<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Http\Resources\Api\External\UserResource;
use App\Models\Organization;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UsersController
{
    public function __invoke(): AnonymousResourceCollection
    {
        /** @var Organization $organization */
        $organization = tenant();

        return UserResource::collection(
            $organization->users()->orderBy('users.id')->get(['users.id', 'users.name', 'users.email', 'users.timezone']),
        );
    }
}
