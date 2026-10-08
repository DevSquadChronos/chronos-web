<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardExportRows;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\Actions\Dashboard\UserDashboardWidgets;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardScope;
use App\Enums\UserDashboardWidget;
use App\Http\Requests\Dashboard\DismissGetStartedRequest;
use App\Http\Requests\Dashboard\UserDashboardRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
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
            'period'            => $window->period,
            'window'            => $window->toArray(),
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

    public function destroyGetStarted(
        DismissGetStartedRequest $request,
        ResolveGetStartedChecklist $checklist,
    ): RedirectResponse {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $checklist->ownerMembership($user, $organization)?->dismissGetStarted();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Checklist dismissed.')]);

        return back();
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(UserDashboardWidgets $widgets, User $user, DashboardWindowDTO $window): array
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
