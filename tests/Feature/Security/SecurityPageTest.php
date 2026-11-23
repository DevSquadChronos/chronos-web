<?php

declare(strict_types = 1);

use App\Enums\GitRemoteAction;
use App\Enums\SuspiciousCommandRule;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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

/** @return array<string, mixed> */
function securityRow(User $viewer, Organization $organization, int $eventId): array
{
    $rows = [];

    actingAs($viewer)
        ->get(securityUrl($organization))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$rows): Assert {
            $rows = $page->toArray()['props']['events']['data'];

            return $page;
        });

    return collect($rows)->firstWhere('id', $eventId);
}

test('a command event shows the command of the trigger that set its title', function (): void {
    [$owner, $organization] = securityOwner();

    $event = $organization->run(function (): SuspiciousActivityEvent {
        $event = SuspiciousActivityEvent::factory()->command(SuspiciousCommandRule::ChronosTampering)->at(now()->subHour())->create(['occurrences' => 2]);

        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create([
            'occurred_at' => now()->subHour(),
            'details'     => ['rule' => 'history_tampering', 'command' => 'history -c'],
        ]);
        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create([
            'occurred_at' => now()->subMinutes(58),
            'details'     => ['rule' => 'chronos_tampering', 'command' => 'launchctl unload chronos.plist', 'shell' => 'zsh'],
        ]);

        return $event;
    });

    expect(securityRow($owner, $organization, $event->id)['details'])->toBe([
        ['label' => 'Rule', 'value' => 'Chronos stopped or removed'],
        ['label' => 'Command', 'value' => 'launchctl unload chronos.plist'],
        ['label' => 'Shell', 'value' => 'zsh'],
    ]);
});

test('a device event shows what the desktop app reported about the device', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);

    $event = $organization->run(function () use ($member): SuspiciousActivityEvent {
        $event = SuspiciousActivityEvent::factory()->by($member)->externalDevice()->subject('KINGSTON')->at(now()->subHour())->create();
        $usb   = UsbDeviceEvent::factory()->create([
            'user_id'        => $member->id,
            'volume_name'    => 'KINGSTON',
            'vendor'         => 'Kingston',
            'model'          => 'DataTraveler 3.0',
            'capacity_bytes' => 31_457_280_000,
            'filesystem'     => 'exfat',
        ]);
        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create(['client_event_id' => $usb->client_event_id]);

        return $event;
    });

    expect(securityRow($owner, $organization, $event->id)['details'])->toBe([
        ['label' => 'Device', 'value' => 'KINGSTON'],
        ['label' => 'Vendor and model', 'value' => 'Kingston DataTraveler 3.0'],
        ['label' => 'Volume name', 'value' => 'KINGSTON'],
        ['label' => 'Capacity', 'value' => '31 GB'],
        ['label' => 'File system', 'value' => 'exfat'],
    ]);
});

test('a git remote event shows the change, repository and addresses', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);

    $event = $organization->run(function () use ($member): SuspiciousActivityEvent {
        $event  = SuspiciousActivityEvent::factory()->by($member)->gitRemoteChanged()->subject('origin')->at(now()->subHour())->create();
        $remote = GitRemoteEvent::factory()->create([
            'user_id'         => $member->id,
            'action'          => GitRemoteAction::Changed,
            'repository_path' => '/Users/ana/Projects/chronos',
            'remote_name'     => 'origin',
            'url'             => 'https://github.com/new/chronos.git',
            'previous_url'    => 'https://github.com/old/chronos.git',
        ]);
        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create(['client_event_id' => $remote->client_event_id]);

        return $event;
    });

    expect(securityRow($owner, $organization, $event->id)['details'])->toBe([
        ['label' => 'Change', 'value' => 'Changed'],
        ['label' => 'Repository', 'value' => '/Users/ana/Projects/chronos'],
        ['label' => 'Remote', 'value' => 'origin'],
        ['label' => 'New address', 'value' => 'https://github.com/new/chronos.git'],
        ['label' => 'Previous address', 'value' => 'https://github.com/old/chronos.git'],
    ]);
});

test('an artificial activity event shows what was reported with the detection', function (): void {
    [$owner, $organization] = securityOwner();

    $event = $organization->run(function (): SuspiciousActivityEvent {
        $event = SuspiciousActivityEvent::factory()->artificialActivity()->at(now()->subHour())->create();
        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create(['details' => ['input_type' => 'mouse', 'duration_seconds' => '600']]);

        return $event;
    });

    expect(securityRow($owner, $organization, $event->id)['details'])->toBe([
        ['label' => 'Input type', 'value' => 'mouse'],
        ['label' => 'Duration seconds', 'value' => '600'],
    ]);
});

test('a reviewed event shows who reviewed it and when', function (): void {
    [$owner, $organization] = securityOwner();
    $admin                  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->reviewed($admin)->at(now()->subHour())->create());

    $row = securityRow($owner, $organization, $event->id);

    expect($row['statusChangedBy'])->toBe($admin->name)
        ->and($row['statusChangedAt'])->toBe('2026-11-23T12:00:00+00:00');
});

test('loading details takes the same number of queries for more events', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);

    $seed = function (int $times) use ($organization, $member): void {
        $organization->run(function () use ($times, $member): void {
            foreach (range(1, $times) as $ignored) {
                $device = SuspiciousActivityEvent::factory()->by($member)->externalDevice()->at(now()->subHour())->create();
                $usb    = UsbDeviceEvent::factory()->create(['user_id' => $member->id]);
                SuspiciousActivityOccurrence::factory()->for($device, 'event')->create(['client_event_id' => $usb->client_event_id]);

                $git    = SuspiciousActivityEvent::factory()->by($member)->gitRemoteChanged()->at(now()->subHour())->create();
                $remote = GitRemoteEvent::factory()->create(['user_id' => $member->id]);
                SuspiciousActivityOccurrence::factory()->for($git, 'event')->create(['client_event_id' => $remote->client_event_id]);

                $command = SuspiciousActivityEvent::factory()->command(SuspiciousCommandRule::ReverseShell)->at(now()->subHour())->create();
                SuspiciousActivityOccurrence::factory()->for($command, 'event')->create(['details' => ['rule' => 'reverse_shell', 'command' => 'nc -l 4444']]);
            }
        });
    };

    $countQueries = function () use ($owner, $organization): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        actingAs($owner)->get(securityUrl($organization))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $seed(1);
    $countQueries();
    $fewEvents = $countQueries();

    $seed(4);

    expect($countQueries())->toBe($fewEvents);
});
