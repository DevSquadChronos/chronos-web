<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

test('an admin of two organizations gets one summary per organization with only that organization\'s people and hours', function (): void {
    Notification::fake();

    ['admin' => $admin, 'organization' => $first, 'project' => $firstProject] = summaryOrganization();

    $pia = summaryMember($first, 'Pia First');
    summaryTrack($first, $pia, $firstProject, '2026-11-17 09:00:00', 7200);

    $second = Organization::factory()->inTimezone('America/Sao_Paulo')->create(['name' => 'Second Org']);
    $second->users()->attach($admin, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::ADMIN)]);
    $secondProject = $second->run(fn() => Project::factory()->create());
    $sam           = summaryMember($second, 'Sam Second');
    summaryTrack($second, $sam, $secondProject, '2026-11-18 09:00:00', 3600);
    summaryTrack($second, $admin, $secondProject, '2026-11-18 10:00:00', 1200);

    summarySend();

    $byOrganization = collect(summariesSentTo($admin))->keyBy('organizationName');

    expect($byOrganization)->toHaveCount(2)
        ->and(summaryRows($byOrganization[$first->name]))->toHaveKeys(['Ada Admin', 'Pia First'])->not->toHaveKey('Sam Second')
        ->and(summaryRows($byOrganization[$first->name])['Ada Admin']['trackedSeconds'])->toBe(0)
        ->and(summaryRows($byOrganization['Second Org']))->toHaveKeys(['Ada Admin', 'Sam Second'])->not->toHaveKey('Pia First')
        ->and(summaryRows($byOrganization['Second Org'])['Ada Admin']['trackedSeconds'])->toBe(1200);
});
