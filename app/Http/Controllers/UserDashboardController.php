<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildUserDashboardExportRows;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\Actions\Dashboard\UserDashboardWidgets;
use App\DTO\Dashboard\UserDashboardWindowDTO;
use App\Enums\DashboardScope;
use App\Enums\UserDashboardWidget;
use App\Http\Requests\Dashboard\UserDashboardRequest;
use App\Models\Organization;
use App\Models\User;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserDashboardController
{
    public function index(
        UserDashboardRequest $request,
        UserDashboardWidgets $widgets,
        ResolveDashboardVisibility $visibility,
        ResolveGetStartedChecklist $checklist,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $request->window();

        return Inertia::render('dashboard/user', [
            'period' => $window->period,
            'window' => [
                'startDate'   => $window->startDate,
                'endDate'     => $window->endDate,
                'isSingleDay' => $window->isSingleDay(),
            ],
            'timezone'          => $window->timezone,
            'hasStoredTimezone' => $user->timezone !== null,
            'viewer'            => [
                'id'     => $user->id,
                'name'   => $user->name,
                'avatar' => $user->avatar,
            ],
            'canViewTeamDashboard' => $visibility->scopeFor($organization, $user) !== DashboardScope::Self,
            'getStarted'           => $checklist->handle($user, $organization),
            ...$this->deferredWidgets($widgets, $user, $window),
        ]);
    }

    public function export(UserDashboardRequest $request, BuildUserDashboardExportRows $rows): StreamedResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $request->window();

        return response()->streamDownload(
            function () use ($rows, $organization, $user, $window): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the dashboard export.');
                }

                fputcsv($output, BuildUserDashboardExportRows::HEADER, escape: '');

                foreach ($rows->handle($organization, $user, $window) as $row) {
                    fputcsv($output, $row, escape: '');
                }

                fclose($output);
            },
            "chronos-time-{$window->startDate}-{$window->endDate}.csv",
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(UserDashboardWidgets $widgets, User $user, UserDashboardWindowDTO $window): array
    {
        return collect(UserDashboardWidget::cases())
            ->mapWithKeys(fn(UserDashboardWidget $widget) => [
                $widget->value => Inertia::defer(
                    fn() => $widgets->resolve($widget, $user, $window),
                    $widget->value,
                    true,
                ),
            ])
            ->all();
    }
}
