<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardExportRows;
use App\Actions\Dashboard\UserDashboardWidgets;
use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\UserDashboardWidget;
use App\Http\Requests\Dashboard\UserDashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\User;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserDashboardController
{
    public function index(
        UserDashboardRequest $request,
        UserDashboardWidgets $widgets,
        ResolveMonitoringSettings $resolveMonitoringSettings,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $request->window();

        $monitoring = $resolveMonitoringSettings->handle($user->organizationRole($organization), $user);

        return Inertia::render('dashboard/user', [
            'period'            => $window->period,
            'window'            => $window->toArray(),
            'timezone'          => $window->timezone,
            'hasStoredTimezone' => $user->timezone !== null,
            'viewer'            => [
                'id'       => $user->id,
                'name'     => $user->name,
                'avatar'   => $user->avatar,
                'role'     => OrganizationUser::roleNameOf($organization, $user),
                'projects' => Project::query()
                    ->active()
                    ->whereKey($user->visibleProjectsIn($organization))
                    ->orderBy('name')
                    ->pluck('name')
                    ->all(),
            ],
            'tracker' => [
                'launchUrl'                 => config()->string('services.dtt_app.launch_uri'),
                'screencastIntervalMinutes' => $monitoring['screenshotCapture'] ? $monitoring['screenshotInterval']->value : null,
            ],
            ...$this->deferredWidgets($widgets, $user, $window),
        ]);
    }

    public function export(UserDashboardRequest $request, BuildDashboardExportRows $export): StreamedResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $request->window();

        return $export->download(
            "chronos-time-{$window->startDate}-{$window->endDate}.csv",
            $organization,
            [$user->id],
            null,
            $window,
            includePerson: false,
        );
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(UserDashboardWidgets $widgets, User $user, DashboardWindowDTO $window): array
    {
        return collect(UserDashboardWidget::cases())
            ->reject(fn(UserDashboardWidget $widget) => $widget === UserDashboardWidget::Timeline && !$window->isSingleDay())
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
