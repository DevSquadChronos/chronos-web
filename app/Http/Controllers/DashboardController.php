<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(): Response
    {
        $registrationsByMonth = DB::table('users')
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total")
            ->where('created_at', '>=', now()->subYears(3)->startOfMonth())
            ->whereNull('deleted_at')
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn(\stdClass $row) => ['month' => $row->month, 'total' => (int) $row->total]);

        $inactiveCount = User::onlyTrashed()->count();

        $unverifiedCount = User::query()->whereNull('email_verified_at')->count();

        return Inertia::render('dashboard', [
            'registrationsByMonth' => $registrationsByMonth,
            'inactiveCount'        => $inactiveCount,
            'unverifiedCount'      => $unverifiedCount,
        ]);
    }
}
