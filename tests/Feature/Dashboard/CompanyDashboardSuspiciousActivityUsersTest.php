<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

function suspiciousActivityUsersUrl(string $slug, string $pattern, array $query = ['period' => 'month']): string
{
    return route('dashboard.company.suspicious-activity.users', ['organization' => $slug, 'pattern' => $pattern, ...$query]);
}

function suspiciousEventsBy(Organization $organization, User $user, string $state, int $count = 1, string $startedAt = '2026-11-18 10:00:00'): void
{
    $organization->run(fn() => SuspiciousActivityEvent::factory()
        ->count($count)
        ->by($user)
        ->{$state}()
        ->at(CarbonImmutable::parse($startedAt, 'UTC'))
        ->create());
}

test('lists the people who ran suspicious commands, most events first and ties by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zephyr']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy Adams']);
    $bob = activeMemberOf($organization);
    $bob->update(['name' => 'Bob Busy']);

    suspiciousEventsBy($organization, $bob, 'suspiciousCommand', 3);
    suspiciousEventsBy($organization, $zoe, 'suspiciousCommand');
    suspiciousEventsBy($organization, $amy, 'suspiciousCommand');
    suspiciousEventsBy($organization, $amy, 'artificialActivity', 4);
    suspiciousEventsBy($organization, $zoe, 'suspiciousCommand', startedAt: '2026-10-20 10:00:00');

    $response = actingAs($owner)->getJson(suspiciousActivityUsersUrl($organization->slug, 'suspicious_command'));

    $response->assertOk()->assertJsonCount(3, 'users');
    expect($response->json('users.*.name'))->toBe(['Bob Busy', 'Amy Adams', 'Zoe Zephyr'])
        ->and($response->json('users.*.value'))->toBe(['3 events', '1 event', '1 event']);
});

test('lists the people with artificial activity by their share of tracked time, highest first', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $heavy        = activeMemberOf($organization);
    $heavy->update(['name' => 'Heavy Jiggler']);
    $light = activeMemberOf($organization);
    $light->update(['name' => 'Light Jiggler']);
    $silent = activeMemberOf($organization);
    $silent->update(['name' => 'Silent Trigger']);
    $commander = activeMemberOf($organization);

    $trigger = function (User $user, ?int $windowSeconds) use ($organization): void {
        $organization->run(function () use ($user, $windowSeconds): void {
            $at    = CarbonImmutable::parse('2026-11-18 10:00:00', 'UTC');
            $event = SuspiciousActivityEvent::factory()->by($user)->artificialActivity()->at($at)->create();
            SuspiciousActivityOccurrence::factory()->create([
                'suspicious_activity_event_id' => $event->id,
                'details'                      => $windowSeconds === null ? null : ['signal' => 'pointer_jiggle', 'window_seconds' => (string) $windowSeconds],
                'window_seconds'               => $windowSeconds,
            ]);
        });
    };

    foreach ([$heavy, $light, $silent] as $person) {
        userDashboardEntry($organization, $person, CarbonImmutable::parse('2026-11-18 08:00', 'UTC'), 10 * 3600);
    }

    $trigger($heavy, 1476);
    $trigger($light, 360);
    $trigger($silent, null);
    suspiciousEventsBy($organization, $commander, 'suspiciousCommand');

    $response = actingAs($owner)->getJson(suspiciousActivityUsersUrl($organization->slug, 'artificial_activity'));

    $response->assertOk()->assertJsonCount(3, 'users');
    expect($response->json('users.*.name'))->toBe(['Heavy Jiggler', 'Light Jiggler', 'Silent Trigger'])
        ->and($response->json('users.*.value'))->toBe(['4.1% of tracked time', '1% of tracked time', '0% of tracked time']);
});

test('returns an empty list when nobody had events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    activeMemberOf($organization);

    actingAs($owner)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'artificial_activity'))
        ->assertOk()
        ->assertJsonCount(0, 'users');
});

test('does not serve the other patterns', function (string $pattern): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->getJson(suspiciousActivityUsersUrl($owner->currentOrganization->slug, $pattern))
        ->assertNotFound();
})->with(['git_remote_changed', 'external_device']);

test('denies a member without company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'suspicious_command'))
        ->assertRedirect();
});

test('refuses a product manager without view security events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    actingAs($manager)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'suspicious_command'))
        ->assertForbidden();
});

test('lists only the managed people to a product manager with view security events', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $managed  = activeMemberOf($organization);
    $stranger = activeMemberOf($organization);
    $project  = $organization->run(fn() => Project::factory()->create());
    attachToProject($organization, $project, $manager);
    attachToProject($organization, $project, $managed);

    suspiciousEventsBy($organization, $managed, 'suspiciousCommand');
    suspiciousEventsBy($organization, $stranger, 'suspiciousCommand');

    actingAs($manager)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'suspicious_command'))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $managed->id);
});

test('measures a managed person\'s artificial activity against their whole tracked time, not only the manager\'s projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $managed        = activeMemberOf($organization);
    $managedProject = $organization->run(fn() => Project::factory()->create());
    $otherProject   = $organization->run(fn() => Project::factory()->create());
    attachToProject($organization, $managedProject, $manager);
    attachToProject($organization, $managedProject, $managed);

    // 2 hours on the manager's project, 8 elsewhere, and 3 hours of artificial activity while on the other project: 30%, not 100%.
    reportsTrack($organization, $managed, $managedProject, '2026-11-18 08:00:00', 2 * 3600);
    reportsTrack($organization, $managed, $otherProject, '2026-11-18 10:00:00', 8 * 3600);
    $organization->run(function () use ($managed): void {
        $at    = CarbonImmutable::parse('2026-11-18 12:00:00', 'UTC');
        $event = SuspiciousActivityEvent::factory()->by($managed)->artificialActivity()->at($at)->create();
        SuspiciousActivityOccurrence::factory()->create([
            'suspicious_activity_event_id' => $event->id,
            'occurred_at'                  => $at,
            'details'                      => ['signal' => 'pointer_jiggle', 'window_seconds' => (string) (3 * 3600)],
            'window_seconds'               => 3 * 3600,
        ]);
    });

    actingAs($manager)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'artificial_activity'))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $managed->id)
        ->assertJsonPath('users.0.value', '30% of tracked time');
});

test('lists a deactivated member who had events in the period', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $gone         = activeMemberOf($organization);

    suspiciousEventsBy($organization, $gone, 'suspiciousCommand');
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    actingAs($owner)
        ->getJson(suspiciousActivityUsersUrl($organization->slug, 'suspicious_command'))
        ->assertOk()
        ->assertJsonPath('users.0.id', $gone->id);
});
