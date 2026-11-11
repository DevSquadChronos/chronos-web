<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\FinishTimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Imports the Time Doctor users, projects and tasks, then adds one worklog job per linked user and 7-day window
 * to the batch, so the batch total (and the progress) grows as the windows are planned.
 * Expected problems with a record are reported and skipped; anything else fails the job, which is retried with a
 * backoff and then listed in the report.
 */
class ImportTimeDoctorEntities implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    private const int WINDOW_DAYS = 7;

    private const int CHUNK = 500;

    private TimeDoctorImportReport $report;

    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    /** Queued after commit: the batch is created inside the start transaction, and a worker must see its row. */
    public function __construct(private readonly Organization $organization)
    {
        $this->onQueue(QueuePriority::LongTimeout->value);
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function failed(?Throwable $exception): void
    {
        $report = new TimeDoctorImportReport((string) $this->batchId);

        $report->fail(
            $report->currentEntity() ?? TimeDoctorImportEntity::User,
            '',
            $exception instanceof TimeDoctorException ? $exception->getMessage() : __('The import failed unexpectedly. Please try again.'),
        );

        FinishTimeDoctorImport::whenOver($this->batch(), $this->organization->id);
    }

    public function handle(EnsureFreshTimeDoctorToken $ensureToken): void
    {
        $this->report = new TimeDoctorImportReport((string) $this->batchId);

        $connection = TimeDoctorConnection::query()->firstOrFail();
        $token      = $ensureToken->handle($connection, forceLogin: $this->attempts() > 1);

        $this->report->working(TimeDoctorImportEntity::User);

        foreach (TimeDoctor::users()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorUser) {
                $email = trim($timeDoctorUser->email ?? '');

                if ($email === '') {
                    $this->report->skip(TimeDoctorImportEntity::User, $timeDoctorUser->id, __('Time Doctor user has no email.'), ['name' => $timeDoctorUser->name]);

                    continue;
                }

                $this->report->record(TimeDoctorImportEntity::User, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importUser($timeDoctorUser, $email)));
            }
        }

        $this->report->working(TimeDoctorImportEntity::Project);

        foreach (TimeDoctor::projects()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorProject) {
                $this->report->record(TimeDoctorImportEntity::Project, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importProject($timeDoctorProject)));
            }
        }

        $this->report->working(TimeDoctorImportEntity::Task);

        foreach (TimeDoctor::tasks()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorTask) {
                if ($timeDoctorTask->projectId === null) {
                    $this->report->skip(TimeDoctorImportEntity::Task, $timeDoctorTask->id, __('Task has no project.'), ['name' => $timeDoctorTask->name]);

                    continue;
                }

                $projectId = $this->projectIdFor($timeDoctorTask->projectId);

                if ($projectId === null) {
                    $this->report->skip(TimeDoctorImportEntity::Task, $timeDoctorTask->id, __('Task project was not imported.'), ['name' => $timeDoctorTask->name]);

                    continue;
                }

                $this->report->record(TimeDoctorImportEntity::Task, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importTask($timeDoctorTask, $projectId)));
            }
        }

        $this->report->working(TimeDoctorImportEntity::TimeEntry);

        $this->planWorklogWindows($connection);
    }

    private function planWorklogWindows(TimeDoctorConnection $connection): void
    {
        $end        = CarbonImmutable::now('UTC')->startOfDay();
        $configured = config('services.time_doctor.history_start');
        $date       = $connection->import_start_date?->toDateString() ?? (is_string($configured) && $configured !== '' ? $configured : null);
        $start      = $date === null ? $end->subYear()->startOfYear() : CarbonImmutable::parse($date, 'UTC')->startOfDay();

        $timeDoctorIds = OrganizationUser::query()
            ->where('organization_id', $this->organization->id)
            ->whereNotNull('time_doctor_id')
            ->orderBy('id')
            ->pluck('time_doctor_id');

        $windows = [];

        foreach ($timeDoctorIds as $timeDoctorId) {
            for ($startsOn = $start; !$startsOn->isAfter($end); $startsOn = $startsOn->addDays(self::WINDOW_DAYS)) {
                $windows[] = new ImportTimeDoctorWorklogWindow($this->organization, $timeDoctorId, $startsOn, min($startsOn->addDays(self::WINDOW_DAYS - 1), $end));
            }
        }

        foreach (array_chunk($windows, self::CHUNK) as $chunk) {
            $this->batch()?->add($chunk);
        }
    }

    private function importUser(TimeDoctorUser $timeDoctorUser, string $email): TimeDoctorRecordOutcome
    {
        $alreadyLinked = OrganizationUser::query()
            ->where('organization_id', $this->organization->id)
            ->where('time_doctor_id', $timeDoctorUser->id)
            ->exists();

        if ($alreadyLinked) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $user = User::query()->where('email', $email)->first();

        if (!$user instanceof User) {
            $user = User::query()->create([
                'name'                    => $timeDoctorUser->name,
                'email'                   => $email,
                'current_organization_id' => $this->organization->id,
            ]);
        }

        $membership = OrganizationUser::query()->forMember($this->organization, $user)->first();

        if ($membership instanceof OrganizationUser) {
            if ($membership->time_doctor_id !== null) {
                $this->report->fail(TimeDoctorImportEntity::User, $timeDoctorUser->id, __('Member is already linked to another Time Doctor user.'), ['name' => $timeDoctorUser->name, 'email' => $email]);

                return TimeDoctorRecordOutcome::Unchanged;
            }

            $membership->time_doctor_id = $timeDoctorUser->id;
            $membership->save();

            return TimeDoctorRecordOutcome::Updated;
        }

        $this->organization->users()->attach($user, [
            'role_id'        => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $timeDoctorUser->id,
            'deactivated_at' => (!$timeDoctorUser->active || $timeDoctorUser->deletedAt instanceof CarbonImmutable) ? now() : null,
        ]);

        $user->refreshOrganizationPermissions($this->organization);

        return TimeDoctorRecordOutcome::Created;
    }

    private function importProject(TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        $linked = Project::query()->where('time_doctor_id', $timeDoctorProject->id)->first();

        if ($linked instanceof Project) {
            return $this->rename($linked, $timeDoctorProject);
        }

        $sameName = Project::query()->where('name', $timeDoctorProject->name)->first();

        if ($sameName instanceof Project) {
            return $this->link($sameName, $timeDoctorProject);
        }

        $project              = new Project(['name' => $timeDoctorProject->name, 'time_doctor_id' => $timeDoctorProject->id]);
        $project->archived_at = $timeDoctorProject->archived ? now() : null;
        $project->save();

        return TimeDoctorRecordOutcome::Created;
    }

    private function rename(Project $project, TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        if ($project->name === $timeDoctorProject->name) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $taken = Project::query()->where('name', $timeDoctorProject->name)->whereKeyNot($project->id)->exists();

        if ($taken) {
            return $this->reject($timeDoctorProject, __('Name already used by another project.'));
        }

        $project->update(['name' => $timeDoctorProject->name]);

        return TimeDoctorRecordOutcome::Updated;
    }

    private function link(Project $project, TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        if ($project->name !== $timeDoctorProject->name) {
            return $this->reject($timeDoctorProject, __('A project with a similar name already exists.'));
        }

        if ($project->time_doctor_id !== null) {
            return $this->reject($timeDoctorProject, __('A project with this name is already linked to another Time Doctor project.'));
        }

        $project->time_doctor_id = $timeDoctorProject->id;

        if ($timeDoctorProject->archived && !$project->isArchived()) {
            $project->archived_at = now();
        }

        $project->save();

        return TimeDoctorRecordOutcome::Updated;
    }

    private function reject(TimeDoctorProject $timeDoctorProject, string $reason): TimeDoctorRecordOutcome
    {
        $this->report->fail(TimeDoctorImportEntity::Project, $timeDoctorProject->id, $reason, ['name' => $timeDoctorProject->name]);

        return TimeDoctorRecordOutcome::Unchanged;
    }

    private function projectIdFor(string $timeDoctorProjectId): ?int
    {
        if (!array_key_exists($timeDoctorProjectId, $this->projectIds)) {
            $id                                     = Project::query()->where('time_doctor_id', $timeDoctorProjectId)->value('id');
            $this->projectIds[$timeDoctorProjectId] = is_numeric($id) ? (int) $id : null;
        }

        return $this->projectIds[$timeDoctorProjectId];
    }

    private function importTask(TimeDoctorTask $timeDoctorTask, int $projectId): TimeDoctorRecordOutcome
    {
        $linked = Task::query()->where('time_doctor_id', $timeDoctorTask->id)->first();

        if ($linked instanceof Task) {
            $linked->fill(['title' => $timeDoctorTask->name, 'project_id' => $projectId]);

            if (!$linked->isDirty()) {
                return TimeDoctorRecordOutcome::Unchanged;
            }

            $linked->save();

            return TimeDoctorRecordOutcome::Updated;
        }

        $sameTitle = Task::query()
            ->where('project_id', $projectId)
            ->whereNull('time_doctor_id')
            ->where('title', $timeDoctorTask->name)
            ->get()
            ->first(fn(Task $task): bool => $task->title === $timeDoctorTask->name);

        if ($sameTitle instanceof Task) {
            $sameTitle->update(['time_doctor_id' => $timeDoctorTask->id]);

            return TimeDoctorRecordOutcome::Updated;
        }

        Task::query()->create([
            'project_id'     => $projectId,
            'title'          => $timeDoctorTask->name,
            'is_ad_hoc'      => false,
            'time_doctor_id' => $timeDoctorTask->id,
        ]);

        return TimeDoctorRecordOutcome::Created;
    }
}
