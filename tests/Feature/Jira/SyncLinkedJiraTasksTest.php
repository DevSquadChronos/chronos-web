<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncLinkedJiraTasks;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;

/** @return list<array<string, mixed>> */
function timeEntriesSnapshot(): array
{
    return TimeEntry::query()->orderBy('id')->get(['id', 'task_id', 'project_id', 'tracked_seconds'])->toArray();
}

test('tasks of a linked jira project become live tasks of its chronos project', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create();
        $unlinked   = JiraProject::factory()->for($connection)->create();
        $jiraTask   = JiraTask::factory()->for($linked)->create(['jira_id' => '20001', 'key' => 'MOB-1', 'name' => 'Login screen']);
        JiraTask::factory()->for($unlinked)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        $task = Task::query()->sole();

        expect($task->organization_id)->toBe($organization->id)
            ->and($task->project_id)->toBe($project->id)
            ->and($task->title)->toBe('Login screen')
            ->and($task->jira_issue_id)->toBe('20001')
            ->and($task->jira_issue_key)->toBe('MOB-1')
            ->and($task->is_from_jira)->toBeTrue()
            ->and($task->jira_task_id)->toBe($jiraTask->id);
    });
});

test('story points and the project rate convert into the task estimate', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create(['hours_per_point' => 3]);
        JiraTask::factory()->for($linked)->estimated(2)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        $task = Task::query()->sole();

        expect($task->story_points)->toBe(2.0)
            ->and($task->estimate_seconds)->toBe(2 * 3 * 3600);
    });
});

test('without a project rate the estimate falls back to the configured default', function (): void {
    config(['jira.hours_per_point' => 2]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create(['hours_per_point' => null]);
        JiraTask::factory()->for($linked)->estimated(5)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->sole()->estimate_seconds)->toBe(5 * 2 * 3600);
    });
});

test('a jira task without story points carries no estimate', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create(['hours_per_point' => 3]);
        JiraTask::factory()->for($linked)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        $task = Task::query()->sole();

        expect($task->story_points)->toBeNull()
            ->and($task->estimate_seconds)->toBeNull();
    });
});

test('relinking retires the old tasks, unlinking retires them and linking back revives the same rows', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $first       = Project::factory()->create();
        $second      = Project::factory()->create();
        $connection  = JiraConnection::factory()->synced()->create();
        $jiraProject = JiraProject::factory()->for($connection)->linkedTo($first)->create();
        $jiraTask    = JiraTask::factory()->for($jiraProject)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        $original  = Task::query()->sole();
        $timeEntry = TimeEntry::factory()->forTask($original)->create();
        $snapshot  = timeEntriesSnapshot();

        $jiraProject->update(['project_id' => $second->id]);
        app(SyncLinkedJiraTasks::class)->handle($connection);

        $moved = Task::query()->where('project_id', $second->id)->sole();

        expect($original->refresh()->jira_task_id)->toBeNull()
            ->and($original->is_from_jira)->toBeTrue()
            ->and($moved->jira_task_id)->toBe($jiraTask->id)
            ->and($moved->id)->not->toBe($original->id);

        $jiraProject->update(['project_id' => null]);
        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->whereNotNull('jira_task_id')->exists())->toBeFalse();

        $jiraProject->update(['project_id' => $first->id]);
        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect($original->refresh()->jira_task_id)->toBe($jiraTask->id)
            ->and($moved->refresh()->jira_task_id)->toBeNull()
            ->and(Task::query()->count())->toBe(2)
            ->and(timeEntriesSnapshot())->toBe($snapshot)
            ->and($timeEntry->refresh()->task_id)->toBe($original->id);
    });
});

test('a legacy task with the same issue id in the linked project is adopted, others stay untouched', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project   = Project::factory()->create();
        $elsewhere = Project::factory()->create();
        $legacy    = Task::factory()->create(['project_id' => $project->id, 'title' => 'Old title', 'jira_issue_id' => '20001', 'jira_issue_key' => 'MOB-1']);
        $untouched = Task::factory()->create(['project_id' => $elsewhere->id, 'title' => 'Old title', 'jira_issue_id' => '20001', 'jira_issue_key' => 'MOB-1']);
        TimeEntry::factory()->forTask($legacy)->create();
        $snapshot   = timeEntriesSnapshot();
        $connection = JiraConnection::factory()->synced()->create();
        $jiraTask   = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create(['jira_id' => '20001', 'key' => 'MOB-1', 'name' => 'Login screen']);

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->count())->toBe(2)
            ->and($legacy->refresh()->is_from_jira)->toBeTrue()
            ->and($legacy->jira_task_id)->toBe($jiraTask->id)
            ->and($legacy->title)->toBe('Login screen')
            ->and($untouched->refresh()->is_from_jira)->toBeFalse()
            ->and($untouched->jira_task_id)->toBeNull()
            ->and($untouched->title)->toBe('Old title')
            ->and(timeEntriesSnapshot())->toBe($snapshot);
    });
});

test('a jira rename updates the title and key', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $jiraTask   = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create(['key' => 'MOB-1', 'name' => 'Login']);
        $task       = Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);

        $jiraTask->update(['key' => 'APP-1', 'name' => 'Login screen']);
        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect($task->refresh()->title)->toBe('Login screen')
            ->and($task->jira_issue_key)->toBe('APP-1')
            ->and(Task::query()->count())->toBe(1);
    });
});

test('a done task whose jira issue is open again is no longer done', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project      = Project::factory()->create();
        $connection   = JiraConnection::factory()->synced()->create();
        $jiraTask     = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create();
        $reopenedTask = Task::factory()->retiredFromJira()->completed()->create(['project_id' => $project->id, 'jira_issue_id' => $jiraTask->jira_id]);

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect($reopenedTask->refresh()->completed_at)->toBeNull()
            ->and($reopenedTask->jira_task_id)->toBe($jiraTask->id);
    });
});

test('a jira task moved to a jira project linked elsewhere is retired in the first and live in the second', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $first      = Project::factory()->create();
        $second     = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $mob        = JiraProject::factory()->for($connection)->linkedTo($first)->create();
        $web        = JiraProject::factory()->for($connection)->linkedTo($second)->create();
        $jiraTask   = JiraTask::factory()->for($mob)->create();
        $task       = Task::factory()->fromJira($jiraTask)->create(['project_id' => $first->id]);
        TimeEntry::factory()->forTask($task)->create();
        $snapshot = timeEntriesSnapshot();

        $jiraTask->update(['jira_project_id' => $web->id]);
        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect($task->refresh()->jira_task_id)->toBeNull()
            ->and(Task::query()->where('project_id', $second->id)->sole()->jira_task_id)->toBe($jiraTask->id)
            ->and(timeEntriesSnapshot())->toBe($snapshot);
    });
});

test("another organization's tasks are never touched", function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();

    $otherTask = $other->run(function () {
        $jiraTask = JiraTask::factory()->for(JiraProject::factory()->linkedTo(Project::factory()->create()))->create();

        return Task::factory()->fromJira($jiraTask)->create(['title' => 'Untouched', 'project_id' => $jiraTask->jiraProject->project_id]);
    });

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create();
        JiraProject::factory()->for($connection)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->count())->toBe(1);
    });

    $other->run(function () use ($otherTask): void {
        expect($otherTask->refresh()->jira_task_id)->not->toBeNull()
            ->and($otherTask->title)->toBe('Untouched')
            ->and(Task::query()->count())->toBe(1);
    });
});

test('completed jira tasks never become new live tasks but keep the tasks they already have', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create();
        $tracked    = JiraTask::factory()->for($linked)->completed()->create();
        JiraTask::factory()->for($linked)->completed()->create();
        $existing = Task::factory()->fromJira($tracked)->create(['project_id' => $project->id]);

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->pluck('id')->all())->toBe([$existing->id])
            ->and($existing->refresh()->jira_task_id)->toBe($tracked->id);
    });
});

test('an epic never becomes a task and the tracked time of an epic task stays', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo($project)->create();
        $story      = JiraTask::factory()->for($linked)->create(['key' => 'WEB-1']);
        $epic       = JiraTask::factory()->for($linked)->epic()->create(['key' => 'WEB-100']);
        $epicTask   = Task::factory()->fromJira($epic)->create(['project_id' => $project->id]);
        JiraTask::factory()->for($linked)->epic()->create(['key' => 'WEB-200']);

        TimeEntry::factory()->forTask($epicTask)->create();

        $before = timeEntriesSnapshot();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        expect(Task::query()->where('jira_issue_key', 'WEB-1')->sole()->jira_task_id)->toBe($story->id)
            ->and(Task::query()->where('jira_issue_key', 'WEB-100')->sole()->id)->toBe($epicTask->id)
            ->and(Task::query()->where('jira_issue_key', 'WEB-200')->exists())->toBeFalse()
            ->and(timeEntriesSnapshot())->toBe($before);
    });
});

test('given jira task ids, only those tasks are written', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project     = Project::factory()->create();
        $connection  = JiraConnection::factory()->synced()->create();
        $jiraProject = JiraProject::factory()->for($connection)->linkedTo($project)->create();
        $clicked     = JiraTask::factory()->for($jiraProject)->create();
        JiraTask::factory()->for($jiraProject)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection, null, [$clicked->id]);

        expect(Task::query()->sole()->jira_task_id)->toBe($clicked->id);
    });
});

test('given jira task ids, a link left in the old project of a relinked jira project moves without a clash', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $old         = Project::factory()->create();
        $new         = Project::factory()->create();
        $connection  = JiraConnection::factory()->synced()->create();
        $jiraProject = JiraProject::factory()->for($connection)->linkedTo($new)->create();
        $jiraTask    = JiraTask::factory()->for($jiraProject)->create();
        $stale       = Task::factory()->fromJira($jiraTask)->create(['project_id' => $old->id]);
        $old->archive();

        app(SyncLinkedJiraTasks::class)->handle($connection, null, [$jiraTask->id]);

        expect($stale->refresh()->jira_task_id)->toBeNull()
            ->and(Task::query()->where('project_id', $new->id)->sole()->jira_task_id)->toBe($jiraTask->id);
    });
});

test('a rate of zero hours per point leaves the task without an estimate', function (): void {
    config(['jira.hours_per_point' => 0]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->synced()->create();
        $linked     = JiraProject::factory()->for($connection)->linkedTo(Project::factory()->create())->create(['hours_per_point' => null]);
        JiraTask::factory()->for($linked)->estimated(5)->create();

        app(SyncLinkedJiraTasks::class)->handle($connection);

        $task = Task::query()->sole();

        expect($task->story_points)->toBe(5.0)
            ->and($task->estimate_seconds)->toBeNull();
    });
});
