<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\DesktopAuthorizeRequest;
use Inertia\Response as InertiaResponse;

class DesktopAuthorizeController
{
    public function __invoke(DesktopAuthorizeRequest $request): InertiaResponse
    {
        //
    }
}
