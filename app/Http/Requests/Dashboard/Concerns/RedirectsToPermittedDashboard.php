<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard\Concerns;

use App\Actions\Dashboard\ResolvePermittedDashboard;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

trait RedirectsToPermittedDashboard
{
    protected function failedAuthorization(): never
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $this->user();

        throw new HttpResponseException(
            redirect(app(ResolvePermittedDashboard::class)->handle($organization, $user))
        );
    }
}
