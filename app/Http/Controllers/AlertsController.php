<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Alerts\ResolveAlertAudiences;
use App\Http\Requests\Alerts\IndexRequest;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class AlertsController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request, ResolveAlertAudiences $resolveAlertAudiences): Response
    {
        $this->authorize('viewAny', Alert::class);

        $filters = $request->filters();

        $alerts = Alert::query()
            ->forAlertsListing(
                match ($filters['status']) {
                    'active' => true,
                    'paused' => false,
                    default  => null,
                },
                $filters['type'],
                $filters['search'],
            )
            ->get();

        $audiences = $resolveAlertAudiences->handle($alerts);

        return Inertia::render('alerts', [
            'alerts'  => $alerts->map(fn(Alert $alert) => [...new AlertResource($alert)->resolve(), ...$audiences[$alert->id]])->all(),
            'filters' => [...$filters, 'type' => $filters['type']?->value],
            'counts'  => $this->statusCounts(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Alert::class);

        return Inertia::render('alerts/placeholder', [
            'title'     => 'New alert',
            'alertName' => null,
        ]);
    }

    public function edit(Alert $alert): Response
    {
        $this->authorize('update', $alert);

        return Inertia::render('alerts/placeholder', [
            'title'     => 'Edit alert',
            'alertName' => $alert->name,
        ]);
    }

    /** @return array{all: int, active: int, paused: int} */
    private function statusCounts(): array
    {
        /** @var object{total: int, active: ?int} $row */
        $row = Alert::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when active then 1 else 0 end) as active')
            ->toBase()
            ->first();

        $total  = (int) $row->total;
        $active = (int) $row->active;

        return ['all' => $total, 'active' => $active, 'paused' => $total - $active];
    }
}
