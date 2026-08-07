<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Admin;

use App\Enums\Can;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    use AuthorizesRequests;

    public function __invoke(Request $request): Response
    {
        $this->authorize(Can::AccessAdmin->value);

        return Inertia::render('admin/dashboard');
    }
}
