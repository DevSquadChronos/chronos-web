<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(DashboardRequest $request): Response
    {
        return Inertia::render('dashboard', [
            'range' => $request->range(),
        ]);
    }
}
