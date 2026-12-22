<?php

declare(strict_types = 1);

use App\Enums\QueuePriority;
use App\Jobs\ExportEstimatesJob;
use App\Models\User;
use App\Notifications\EstimatesExportFailed;
use App\Notifications\EstimatesExportReady;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

function queuedEstimatesExport(User $viewer, array $data = []): ExportEstimatesJob
{
    Queue::fake();

    actingAs($viewer)->post(route('reports.estimates.export.queue', ['organization' => $viewer->currentOrganization->slug]), $data);

    /** @var ExportEstimatesJob $job */
    $job = Queue::pushed(ExportEstimatesJob::class)->sole();

    return $job;
}

function runEstimatesExport(ExportEstimatesJob $job): void
{
    $job->organization->run(fn() => app()->call([$job, 'handle']));
}

function readyExportUrl(User $viewer): string
{
    $url = null;

    Notification::assertSentTo($viewer, EstimatesExportReady::class, function (EstimatesExportReady $notification) use (&$url): bool {
        $url = $notification->downloadUrl;

        return true;
    });

    return (string) $url;
}

beforeEach(function (): void {
    Storage::fake();
    Notification::fake();
});

test('the job stores the same csv as the direct download and emails a link', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-418', 8, 21 * ESTIMATE_HOUR, ['sprint_jira_id' => '42', 'sprint_name' => 'Sprint 42']);

    $direct = estimatesExport($owner, ['estimate_group' => 'sprint'])->streamedContent();
    $job    = queuedEstimatesExport($owner, ['estimate_group' => 'sprint']);

    runEstimatesExport($job);

    $path = "exports/{$organization->id}/estimates/{$job->uuid}.csv";

    expect(Storage::get($path))->toBe($direct)
        ->and(readyExportUrl($owner))->toContain("/reports/estimates/exports/{$job->uuid}");

    Queue::assertPushed(CallQueuedClosure::class, fn(CallQueuedClosure $closure) => $closure->queue === QueuePriority::LowPriority->value
        && $closure->delay?->toDateString() === now()->addDays(7)->toDateString());
});

test('a failed export emails the user and stores nothing', function (): void {
    ['owner' => $owner] = reportsOrganization();

    $job = queuedEstimatesExport($owner);
    $job->failed(new RuntimeException('boom'));

    Notification::assertSentTo($owner, EstimatesExportFailed::class);
    Notification::assertNotSentTo($owner, EstimatesExportReady::class);

    expect(Storage::allFiles())->toBeEmpty();
});

test('the emailed link downloads the export for the user who requested it', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 1);

    runEstimatesExport(queuedEstimatesExport($owner, ['estimate_group' => 'epic']));

    actingAs($owner)->get(readyExportUrl($owner))
        ->assertOk()
        ->assertDownload('estimates-vs-actuals-epic.csv');
});

test('an expired link sends the user back to the report', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    runEstimatesExport(queuedEstimatesExport($owner));
    $url = readyExportUrl($owner);

    $this->travel(8)->days();

    actingAs($owner)->get($url)
        ->assertRedirect(reportsUrl($organization, ['tab' => 'estimates']))
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', 'This export link has expired. Export again from the report.');
});

test('a link whose file was removed sends the user back to the report', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    runEstimatesExport(queuedEstimatesExport($owner));
    Storage::deleteDirectory('exports');

    actingAs($owner)->get(readyExportUrl($owner))->assertRedirect(reportsUrl($organization, ['tab' => 'estimates']));
});

test('someone moved to the developer role can no longer use their emailed link', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    runEstimatesExport(queuedEstimatesExport($manager));
    $url = readyExportUrl($manager);

    $organization->users()->updateExistingPivot($manager->id, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager->fresh())->get($url)->assertForbidden();
});

test('another user cannot use the emailed link', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    runEstimatesExport(queuedEstimatesExport($owner));

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['current_organization_id' => $organization->id]);

    actingAs($admin)->get(readyExportUrl($owner))->assertForbidden();
});

test('the link validity follows the configured number of days', function (): void {
    config(['reports.estimates_export.link_days' => 2]);

    ['owner' => $owner] = reportsOrganization();

    runEstimatesExport(queuedEstimatesExport($owner));
    $url = readyExportUrl($owner);

    $this->travel(3)->days();

    actingAs($owner)->get($url)->assertRedirect();
});

test('the export limits default to 1000 tasks and 7 days', function (): void {
    expect(config('reports.estimates_export'))->toBe(['sync_limit' => 1000, 'link_days' => 7]);
});

test('the ready mail links to the file and says when the link expires', function (): void {
    app()->setLocale('en');

    $mail = new EstimatesExportReady('https://files.test/export.csv', CarbonImmutable::parse('2026-11-05'))->toMail(new User());

    expect($mail->subject)->toBe('Your estimates export is ready')
        ->and($mail->actionUrl)->toBe('https://files.test/export.csv')
        ->and($mail->outroLines)->toBe(['This link expires on Nov 5, 2026.']);
});

test('the failure mail leads back to the estimates report of the same organization', function (): void {
    app()->setLocale('en');
    $organization = reportsOrganization()['organization'];

    $mail = new EstimatesExportFailed($organization)->toMail(new User());

    expect($mail->subject)->toBe('Your estimates export failed')
        ->and($mail->actionUrl)->toBe(route('reports.index', ['organization' => $organization->slug, 'tab' => 'estimates']));
});
