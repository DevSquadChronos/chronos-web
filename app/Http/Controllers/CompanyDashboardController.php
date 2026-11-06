<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildCompanyExportRows;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\CompanyDashboardWidget;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyDashboardController
{
    public function index(CompanyDashboardRequest $request, ResolveCompanyDashboardQuery $resolveQuery): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveQuery->handle($organization, $request);

        return Inertia::render('dashboard/company', [
            'period'      => $query->window->period,
            'window'      => [...$query->window->toArray(), 'days' => count($query->window->days())],
            'timezone'    => $query->window->timezone,
            'previous'    => ['startDate' => $query->previous->startDate, 'endDate' => $query->previous->endDate],
            'filters'     => ['role' => $query->roleSlug],
            'roles'       => $this->rolesWithMembers($organization),
            'companyName' => $organization->name,
            'exportHref'  => route('dashboard.company.export', [
                'organization' => $organization->slug,
                ...$request->only(['period', 'start', 'end', 'role']),
            ]),
            ...$this->deferredWidgets($query),
        ]);
    }

    public function export(
        CompanyDashboardRequest $request,
        ResolveCompanyDashboardQuery $resolveQuery,
        BuildCompanyExportRows $buildRows,
    ): StreamedResponse {
        /** @var Organization $organization */
        $organization = tenant();

        $query    = $resolveQuery->handle($organization, $request);
        $rows     = $buildRows->handle($query);
        $filename = "chronos-company-{$query->window->startDate}-{$query->window->endDate}"
            . ($query->roleSlug !== null ? "-{$query->roleSlug}" : '') . '.csv';

        return response()->streamDownload(
            function () use ($rows): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the company export.');
                }

                foreach ($rows as $row) {
                    fputcsv($output, $row, escape: '');
                }

                fclose($output);
            },
            $filename,
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /** @return list<array{slug: string, name: string}> */
    private function rolesWithMembers(Organization $organization): array
    {
        /** @var list<array{slug: string, name: string}> $roles */
        $roles = DB::table('roles')
            ->where('roles.organization_id', $organization->id)
            ->whereExists(fn($members) => $members
                ->from('organization_user')
                ->whereColumn('organization_user.role_id', 'roles.id')
                ->where('organization_user.organization_id', $organization->id))
            ->orderBy('roles.name')
            ->get(['roles.slug', 'roles.name'])
            ->map(fn(object $role) => ['slug' => (string) $role->slug, 'name' => (string) $role->name])
            ->all();

        return $roles;
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(CompanyDashboardQueryDTO $query): array
    {
        return collect(CompanyDashboardWidget::cases())
            ->mapWithKeys(fn(CompanyDashboardWidget $widget) => [
                $widget->value => Inertia::defer(fn() => $widget->measure($query), $widget->value),
            ])
            ->all();
    }
}
