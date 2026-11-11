<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->withoutVite();
});

function timeDoctorPageRoute(object $organization): string
{
    return route('integrations.time-doctor.show', ['organization' => $organization->slug]);
}

/** @return array<string, mixed> */
function loginFake(): array
{
    return ['td.test/api/1.0/login' => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]])];
}

test('the page has no import before one started', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page->where('timeDoctorImport', null));
});

test('a running import shows the batch progress', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake(loginFake());
    config(['queue.default' => 'database']);

    actingAs($owner)->post(route('integrations.time-doctor.imports.store', ['organization' => $organization->slug]))->assertRedirect();

    actingAs($owner)->get(timeDoctorPageRoute($organization))->assertInertia(fn(Assert $page) => $page
        ->where('timeDoctorImport.state', 'running')
        ->where('timeDoctorImport.progress', 0)
        ->where('timeDoctorImport.totalJobs', 1)
        ->where('timeDoctorImport.processedJobs', 0)
        ->where('timeDoctorImport.startedBy', $owner->name)
        ->where('timeDoctorImport.phase', null)
        ->has('timeDoctorImport.summary', 5));
});

test('a finished import shows the saved summary with skipped items capped and counted', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    $users                  = array_map(fn(int $i) => ['id' => "u{$i}", 'email' => null, 'name' => "No mail {$i}", 'active' => true, 'deletedAt' => null], range(1, TimeDoctorImportReport::ITEM_LIMIT + 5));
    Http::fake([
        ...loginFake(),
        'td.test/api/1.0/users*'    => Http::response(['data' => $users]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $this->runTimeDoctorImport($organization, $owner);

    actingAs($owner)->get(timeDoctorPageRoute($organization))->assertInertia(fn(Assert $page) => $page
        ->where('timeDoctorImport.state', 'finished')
        ->where('timeDoctorImport.progress', 100)
        ->where('timeDoctorImport.summary.0.entity', 'user')
        ->where('timeDoctorImport.summary.0.skipped', TimeDoctorImportReport::ITEM_LIMIT + 5)
        ->where('timeDoctorImport.skipped.total', TimeDoctorImportReport::ITEM_LIMIT + 5)
        ->has('timeDoctorImport.skipped.items', TimeDoctorImportReport::ITEM_LIMIT)
        ->where('timeDoctorImport.failed.total', 0)
        ->whereType('timeDoctorImport.finishedAt', 'string')
        ->has('timeDoctorImport.notes', 1));
});

test('a partial failure shows finished with failures and lists the failed items', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        ...loginFake(),
        'td.test/api/1.0/users*'    => Http::response([], 500),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $this->runTimeDoctorImport($organization, $owner);

    actingAs($owner)->get(timeDoctorPageRoute($organization))->assertInertia(fn(Assert $page) => $page
        ->where('timeDoctorImport.state', 'finished_with_failures')
        ->where('timeDoctorImport.progress', 100)
        ->where('timeDoctorImport.failedJobs', 1)
        ->where('timeDoctorImport.failed.total', 1)
        ->where('timeDoctorImport.failed.items.0.entity', 'user'));
});

test('a finished import keeps its state and summary after the batch row is pruned', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        ...loginFake(),
        'td.test/api/1.0/users*'    => Http::response([], 500),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $this->runTimeDoctorImport($organization, $owner);
    DB::table('job_batches')->delete();

    actingAs($owner)->get(timeDoctorPageRoute($organization))->assertInertia(fn(Assert $page) => $page
        ->where('timeDoctorImport.state', 'finished_with_failures')
        ->where('timeDoctorImport.progress', 100)
        ->where('timeDoctorImport.failedJobs', 1)
        ->where('timeDoctorImport.failed.total', 1));
});
