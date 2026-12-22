<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Alerts\CreateAlert;
use App\Actions\Alerts\DuplicateAlert;
use App\Actions\Alerts\ResolveAlertAudiences;
use App\Actions\Alerts\SummarizeAlert;
use App\Actions\Alerts\UpdateAlert;
use App\Enums\AlertRecipient;
use App\Enums\AlertStatusFilter;
use App\Enums\AlertType;
use App\Enums\Language;
use App\Http\Requests\Alerts\IndexRequest;
use App\Http\Requests\Alerts\StoreRequest;
use App\Http\Requests\Alerts\UpdateRequest;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\AlertQaMode;
use App\Support\AlertTriggerOptions;
use Closure;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class AlertsController
{
    use AuthorizesRequests;

    private const int PER_PAGE = 15;

    public function index(IndexRequest $request, ResolveAlertAudiences $resolveAlertAudiences): Response
    {
        $this->authorize('viewAny', Alert::class);

        return $this->renderAlertsPage($request, $resolveAlertAudiences);
    }

    public function create(IndexRequest $request, ResolveAlertAudiences $resolveAlertAudiences, SummarizeAlert $summarizeAlert): Response
    {
        $this->authorize('create', Alert::class);

        return $this->renderAlertsPage($request, $resolveAlertAudiences, fn(): array => $this->editorFor(null, $summarizeAlert));
    }

    public function store(StoreRequest $request, CreateAlert $createAlert): RedirectResponse
    {
        $alert = $createAlert->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name created', ['name' => $alert->name])]);

        /** @var Organization $organization */
        $organization = tenant();

        return to_route('alerts.index', ['organization' => $organization->slug]);
    }

    public function edit(IndexRequest $request, ResolveAlertAudiences $resolveAlertAudiences, SummarizeAlert $summarizeAlert, Alert $alert): Response
    {
        $this->authorize('update', $alert);

        return $this->renderAlertsPage($request, $resolveAlertAudiences, fn(): array => $this->editorFor($alert, $summarizeAlert));
    }

    public function update(UpdateRequest $request, Alert $alert, UpdateAlert $updateAlert): RedirectResponse
    {
        $updateAlert->handle($alert, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved')]);

        /** @var Organization $organization */
        $organization = tenant();

        return to_route('alerts.index', ['organization' => $organization->slug, ...$request->listFilters()]);
    }

    public function pause(Alert $alert): RedirectResponse
    {
        $this->authorize('update', $alert);

        $alert->update(['active' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name paused', ['name' => $alert->name])]);

        return back();
    }

    public function resume(Alert $alert): RedirectResponse
    {
        $this->authorize('update', $alert);

        $alert->update(['active' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name resumed', ['name' => $alert->name])]);

        return back();
    }

    public function duplicate(Alert $alert, DuplicateAlert $duplicateAlert): RedirectResponse
    {
        $this->authorize('create', Alert::class);

        $duplicateAlert->handle($alert);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name duplicated', ['name' => $alert->name])]);

        return back();
    }

    public function destroy(Alert $alert): RedirectResponse
    {
        $this->authorize('delete', $alert);

        $alert->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted', ['name' => $alert->name])]);

        return back();
    }

    /**
     * The list props are closures, so opening or closing the alert sheet with a partial visit skips them.
     *
     * @param ?Closure(): array<string, mixed> $editor
     */
    private function renderAlertsPage(IndexRequest $request, ResolveAlertAudiences $resolveAlertAudiences, ?Closure $editor = null): Response
    {
        $filters = $request->filters();

        $props = [
            'alerts'  => fn(): LengthAwarePaginator => $this->alertRows($filters, $resolveAlertAudiences),
            'filters' => fn(): array => [...$filters, 'status' => $filters['status']->value, 'type' => $filters['type']?->value],
            'counts'  => fn(): array => $this->statusCounts(),
            'editor'  => $editor,
        ];

        if ($editor instanceof Closure) {
            $props['formOptions'] = fn(): array => $this->formOptions();
        }

        return Inertia::render('alerts', $props);
    }

    /**
     * One page of the filtered alerts. A page past the end, such as after deleting the last alert of the last page, falls back to the last page.
     *
     * @param array{status: AlertStatusFilter, type: ?AlertType, search: ?string} $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function alertRows(array $filters, ResolveAlertAudiences $resolveAlertAudiences): LengthAwarePaginator
    {
        $query = Alert::query()->forAlertsListing(
            $filters['status']->isActive(),
            $filters['type'],
            $filters['search'],
        );

        $alerts = $query->clone()->paginate(self::PER_PAGE);

        if ($alerts->isEmpty() && $alerts->currentPage() > 1) {
            $alerts = $query->paginate(self::PER_PAGE, ['*'], 'page', $alerts->lastPage());
        }

        $audiences = $resolveAlertAudiences->handle($alerts->getCollection());

        return $alerts
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn(Alert $alert): array => $this->alertRow($alert, $audiences[$alert->id]));
    }

    /**
     * @param array<string, mixed> $audience
     * @return array<string, mixed>
     */
    private function alertRow(Alert $alert, array $audience): array
    {
        return [...new AlertResource($alert)->resolve(), ...$audience];
    }

    /**
     * The alert being created or edited, with the defaults filling every field its type or audience leaves unused.
     *
     * @return array{mode: 'create'|'edit', alert: array<string, mixed>, archivedProjects: array<int, array{value: string, label: string}>, summary: array<string, mixed>}
     */
    private function editorFor(?Alert $alert, SummarizeAlert $summarizeAlert): array
    {
        $draft = $alert ?? new Alert([
            'name'        => '',
            'type'        => AlertType::Hourly,
            'every_hours' => AlertTriggerOptions::DEFAULT_EVERY_HOURS,
            'message'     => AlertType::Hourly->defaultMessage(),
        ]);

        return [
            'mode'  => $alert instanceof Alert ? 'edit' : 'create',
            'alert' => [
                'id'                   => $alert?->id,
                'name'                 => $draft->name,
                'type'                 => $draft->type->value,
                'every_hours'          => $this->hours($draft->every_hours) ?? AlertTriggerOptions::DEFAULT_EVERY_HOURS,
                'thresholds'           => $draft->thresholds ?? AlertTriggerOptions::DEFAULT_THRESHOLDS,
                'idle_percent'         => $draft->idle_percent ?? AlertTriggerOptions::DEFAULT_IDLE_PERCENT,
                'idle_after_hours'     => $this->hours($draft->idle_after_hours) ?? AlertTriggerOptions::DEFAULT_IDLE_AFTER_HOURS,
                'project_ids'          => $draft->project_ids,
                'audience'             => $draft->audience->value,
                'role_ids'             => $draft->role_ids,
                'member_ids'           => $draft->member_ids,
                'recipients'           => $draft->recipients->map(fn(AlertRecipient $recipient): string => $recipient->value)->values()->all(),
                'message'              => $draft->message,
                'name_translations'    => $this->variants($draft->name_translations),
                'message_translations' => $this->variants($draft->message_translations),
            ],
            'archivedProjects' => $this->archivedProjects($draft),
            'summary'          => $summarizeAlert->handle($draft),
        ];
    }

    /**
     * Projects archived after the alert picked them. The sheet still lists them, so the admin can see and remove them.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function archivedProjects(Alert $alert): array
    {
        if ($alert->project_ids === []) {
            return [];
        }

        return Project::query()
            ->archived()
            ->whereIn('id', $alert->project_ids)
            ->orderBy('name')
            ->select(['id', 'name'])
            ->get()
            ->map(fn(Project $project): array => ['value' => (string) $project->id, 'label' => $project->name])
            ->all();
    }

    /**
     * The variants as the sheet's fields, empty text for a language without one.
     *
     * @param ?array<string, string> $translations
     * @return array{pt: string, es: string}
     */
    private function variants(?array $translations): array
    {
        return [
            Language::Pt->value => $translations[Language::Pt->value] ?? '',
            Language::Es->value => $translations[Language::Es->value] ?? '',
        ];
    }

    /** Stored hours read back as the option values, e.g. "1.0" → "1". */
    private function hours(?string $hours): ?string
    {
        return is_null($hours) ? null : rtrim(rtrim($hours, '0'), '.');
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $isQaMode = AlertQaMode::enabled();

        return [
            'types' => array_map(fn(AlertType $type): array => [
                'value'           => $type->value,
                'label'           => $type->label(),
                'description'     => $type->description(),
                'defaultMessage'  => $type->defaultMessage(),
                'defaultMessages' => [
                    Language::Pt->value => $type->defaultMessage(Language::Pt),
                    Language::Es->value => $type->defaultMessage(Language::Es),
                ],
                'variables' => $type->variables(),
            ], AlertType::cases()),
            'triggers' => [
                'everyHours'     => $isQaMode ? AlertQaMode::everyHours() : AlertTriggerOptions::EVERY_HOURS,
                'thresholds'     => $isQaMode ? AlertQaMode::thresholds() : AlertTriggerOptions::THRESHOLDS,
                'idlePercents'   => $isQaMode ? AlertQaMode::idlePercents() : AlertTriggerOptions::IDLE_PERCENTS,
                'idleAfterHours' => $isQaMode ? AlertQaMode::idleAfterHours() : AlertTriggerOptions::IDLE_AFTER_HOURS,
                'qa'             => [
                    'everyHours'     => $isQaMode ? AlertTriggerOptions::EVERY_HOURS_QA : [],
                    'thresholds'     => $isQaMode ? AlertTriggerOptions::THRESHOLDS_QA : [],
                    'idlePercents'   => $isQaMode ? AlertTriggerOptions::IDLE_PERCENTS_QA : [],
                    'idleAfterHours' => $isQaMode ? AlertTriggerOptions::IDLE_AFTER_HOURS_QA : [],
                ],
            ],
            'projects' => Project::query()
                ->active()
                ->withoutCalendar()
                ->orderBy('name')
                ->select(['id', 'name'])
                ->get()
                ->map(fn(Project $project): array => ['value' => (string) $project->id, 'label' => $project->name])
                ->all(),
            'roles' => Role::query()
                ->orderBy('name')
                ->select(['id', 'name'])
                ->get()
                ->map(fn(Role $role): array => ['value' => (string) $role->id, 'label' => $role->name])
                ->all(),
            'members' => $organization->activeUsers()
                ->select(['users.id', 'users.name'])
                ->orderBy('name')
                ->get()
                ->map(fn(User $user): array => ['value' => (string) $user->id, 'label' => $user->name])
                ->all(),
            'recipients' => array_map(fn(AlertRecipient $recipient): array => [
                'value'       => $recipient->value,
                'label'       => $recipient->label(),
                'description' => $recipient->description(),
            ], AlertRecipient::cases()),
        ];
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
