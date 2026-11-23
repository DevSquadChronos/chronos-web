<?php

declare(strict_types = 1);

use App\Enums\SuspiciousCommandRule;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{0: User, 1: Organization} */
function securityOwner(): array
{
    $owner = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    return [$owner, $owner->currentOrganization];
}

/** @param array<string, mixed> $query */
function securityUrl(Organization $organization, array $query = []): string
{
    return route('security.index', ['organization' => $organization->slug, ...$query]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-23 12:00:00', 'UTC'));
});

test('the security page lists the last 7 days of events newest first', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);

    [$older, $newest] = $organization->run(fn() => [
        SuspiciousActivityEvent::factory()->by($member)->command(SuspiciousCommandRule::ChronosTampering)->at(now()->subDays(3))->create(),
        SuspiciousActivityEvent::factory()->by($member)->externalDevice()->subject('KINGSTON')->at(now()->subHours(2))->create(['occurrences' => 3]),
    ]);

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('security')
            ->has('events.data', 2)
            ->where('events.data.0.id', $newest->id)
            ->where('events.data.1.id', $older->id)
            ->where('events.data.0', [
                'id'              => $newest->id,
                'startedAt'       => '2026-11-23T10:00:00+00:00',
                'severity'        => 'high',
                'type'            => 'device',
                'title'           => 'External device connected: KINGSTON',
                'person'          => ['id' => $member->id, 'name' => $member->name, 'avatar' => $member->avatar],
                'status'          => 'open',
                'occurrences'     => 3,
                'lastOccurredAt'  => '2026-11-23T10:00:00+00:00',
                'statusChangedBy' => null,
                'statusChangedAt' => null,
                'computer'        => null,
                'details'         => [],
                'dayUrl'          => null,
                'canChangeStatus' => true,
            ])
            ->where('events.data.1.title', 'Chronos stopped or removed')
            ->where('events.data.1.type', 'command')
            ->where('filters.period', 'last-7-days')
            ->where('filters.start', '2026-11-17')
            ->where('filters.end', '2026-11-23')
            ->where('timezone', 'UTC'));
});

test('an event older than the period is not listed or counted by type but still counts as open', function (): void {
    [$owner, $organization] = securityOwner();

    $organization->run(function (): void {
        SuspiciousActivityEvent::factory()->artificialActivity()->at(now()->subDays(9))->create();
        SuspiciousActivityEvent::factory()->gitRemoteChanged()->at(now()->subDay())->create();
        SuspiciousActivityEvent::factory()->externalDevice()->at(now()->subDays(2))->create();
    });

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('events.data', 2)
            ->where('typeCounts', ['all' => 2, 'command' => 1, 'device' => 1, 'pattern' => 0])
            ->where('summary.open', 3));
});

test('the summary counts open and open high severity events of the whole organization and the last event time', function (): void {
    [$owner, $organization] = securityOwner();

    $organization->run(function () use ($owner): void {
        SuspiciousActivityEvent::factory()->externalDevice()->at(now()->subDays(20))->create();
        SuspiciousActivityEvent::factory()->command(SuspiciousCommandRule::HistoryTampering)->at(now()->subDay())->create();
        SuspiciousActivityEvent::factory()->command(SuspiciousCommandRule::ReverseShell)->reviewed($owner)->at(now()->subMinutes(30))->create();
    });

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('summary', [
            'open'        => 2,
            'openHigh'    => 1,
            'lastEventAt' => '2026-11-23T11:30:00+00:00',
        ]));
});

test('an organization with no events gets an empty page', function (): void {
    [$owner, $organization] = securityOwner();

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('events.data', 0)
            ->where('typeCounts', ['all' => 0, 'command' => 0, 'device' => 0, 'pattern' => 0])
            ->where('summary', ['open' => 0, 'openHigh' => 0, 'lastEventAt' => null]));
});

test('a member without the view security events permission is forbidden', function (string $role): void {
    [, $organization] = securityOwner();
    $member           = activeMemberOf($organization, $role);

    actingAs($member)->get(securityUrl($organization))->assertForbidden();
})->with([
    'manager'   => [DefaultOrganizationRoles::MANAGER],
    'developer' => [DefaultOrganizationRoles::MEMBER],
]);

test('a workspace admin sees the page and cannot change the status of their own events', function (): void {
    [, $organization] = securityOwner();
    $admin            = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->forceFill(['current_organization_id' => $organization->id])->save();

    $organization->run(fn() => SuspiciousActivityEvent::factory()->by($admin)->at(now()->subHour())->create());

    actingAs($admin)
        ->get(securityUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('events.data.0.canChangeStatus', false));
});

test('events are paginated 25 per page and a page past the end shows the last page', function (): void {
    [$owner, $organization] = securityOwner();

    $organization->run(fn() => SuspiciousActivityEvent::factory()->count(26)->at(now()->subHour())->create());

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->has('events.data', 25)->where('events.last_page', 2));

    actingAs($owner)
        ->get(securityUrl($organization, ['page' => 5]))
        ->assertInertia(fn(Assert $page) => $page->has('events.data', 1)->where('events.current_page', 2));
});

test('the page encrypts its browser history because it carries command text', function (): void {
    [$owner, $organization] = securityOwner();

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertInertia(fn(Assert $page) => expect($page->toArray()['encryptHistory'] ?? false)->toBeTrue());
});
