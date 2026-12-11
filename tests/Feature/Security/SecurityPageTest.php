<?php

declare(strict_types = 1);

use App\Enums\GitRemoteAction;
use App\Enums\OrganizationPermission;
use App\Enums\SuspiciousCommandRule;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\Role;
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
                'day'             => ['member' => $member->id, 'date' => '2026-11-23'],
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

/** @return list<int> */
function securityListedIds(User $viewer, Organization $organization, array $query = []): array
{
    $ids = [];

    actingAs($viewer)
        ->get(securityUrl($organization, $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids): Assert {
            $ids = array_column($page->toArray()['props']['events']['data'], 'id');

            return $page;
        });

    return $ids;
}

test('events are filtered by type, person and status while the type counts ignore person and status', function (): void {
    [$owner, $organization] = securityOwner();
    $ana                    = activeMemberOf($organization);
    $bruno                  = activeMemberOf($organization);

    [$anaDevice, $anaGit, $anaReviewedDevice, $brunoDevice] = $organization->run(fn() => [
        SuspiciousActivityEvent::factory()->by($ana)->externalDevice()->at(now()->subHours(1))->create(),
        SuspiciousActivityEvent::factory()->by($ana)->gitRemoteChanged()->at(now()->subHours(2))->create(),
        SuspiciousActivityEvent::factory()->by($ana)->externalDevice()->reviewed($owner)->at(now()->subHours(3))->create(),
        SuspiciousActivityEvent::factory()->by($bruno)->externalDevice()->at(now()->subHours(4))->create(),
    ]);

    expect(securityListedIds($owner, $organization, ['type' => 'device']))->toBe([$anaDevice->id, $anaReviewedDevice->id, $brunoDevice->id])
        ->and(securityListedIds($owner, $organization, ['type' => 'command']))->toBe([$anaGit->id])
        ->and(securityListedIds($owner, $organization, ['person' => $ana->id, 'status' => 'open']))->toBe([$anaDevice->id, $anaGit->id]);

    actingAs($owner)
        ->get(securityUrl($organization, ['person' => $ana->id, 'status' => 'open', 'search' => 'git']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('typeCounts', ['all' => 4, 'command' => 1, 'device' => 3, 'pattern' => 0])
            ->where('filters.person', $ana->id)
            ->where('filters.status', 'open')
            ->where('filters.search', 'git'));
});

test('unknown filter, period, sort and direction values fall back to the defaults', function (): void {
    [$owner, $organization] = securityOwner();

    $organization->run(fn() => SuspiciousActivityEvent::factory()->count(2)->at(now()->subHour())->create());

    actingAs($owner)
        ->get(securityUrl($organization, ['type' => 'virus', 'status' => 'resolved', 'sort' => 'password', 'period' => 'forever', 'direction' => 'sideways', 'person' => 'abc']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('events.data', 2)
            ->where('filters.type', null)
            ->where('filters.status', null)
            ->where('filters.sort', 'time')
            ->where('filters.period', 'last-7-days')
            ->where('filters.direction', 'desc')
            ->where('filters.person', null));
});

test('each preset period covers its days in the viewer timezone', function (string $period, string $start, string $end): void {
    [$owner, $organization] = securityOwner();

    actingAs($owner)
        ->get(securityUrl($organization, ['period' => $period]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('filters.period', $period)
            ->where('filters.start', $start)
            ->where('filters.end', $end));
})->with([
    'last 2 weeks' => ['last-2-weeks', '2026-11-10', '2026-11-23'],
    'this month'   => ['this-month', '2026-11-01', '2026-11-23'],
]);

test('a custom range follows the viewer timezone', function (): void {
    [$owner, $organization] = securityOwner();
    $owner->update(['timezone' => 'America/Sao_Paulo']);

    [$lateOnThe19th, $onThe20th] = $organization->run(fn() => [
        SuspiciousActivityEvent::factory()->at(CarbonImmutable::parse('2026-11-20 02:00:00', 'UTC'))->create(),
        SuspiciousActivityEvent::factory()->at(CarbonImmutable::parse('2026-11-20 15:00:00', 'UTC'))->create(),
    ]);

    expect(securityListedIds($owner, $organization, ['period' => 'range', 'start' => '2026-11-20', 'end' => '2026-11-20']))->toBe([$onThe20th->id])
        ->and(securityListedIds($owner, $organization, ['period' => 'range', 'start' => '2026-11-19', 'end' => '2026-11-19']))->toBe([$lateOnThe19th->id]);
});

test('an invalid custom range is rejected and opens the security page with its defaults', function (array $query, string $field): void {
    [$owner, $organization] = securityOwner();

    actingAs($owner)
        ->from(route('dashboard.index', ['organization' => $organization->slug]))
        ->get(securityUrl($organization, ['period' => 'range', ...$query]))
        ->assertRedirect(securityUrl($organization))
        ->assertSessionHasErrors($field);
})->with([
    'longer than 45 days'     => [['start' => '2026-09-01', 'end' => '2026-10-16'], 'end'],
    'ending before it starts' => [['start' => '2026-11-20', 'end' => '2026-11-19'], 'end'],
    'starting in the future'  => [['start' => '2026-11-24', 'end' => '2026-11-25'], 'start'],
    'missing the end'         => [['start' => '2026-11-20'], 'end'],
]);

test('search matches the person name, the subject and the event title', function (string $search, string $expected): void {
    [$owner, $organization] = securityOwner();
    $ana                    = activeMemberOf($organization);
    $ana->update(['name' => 'Ana Souza']);

    $events = $organization->run(fn() => [
        'person'  => SuspiciousActivityEvent::factory()->by($ana)->artificialActivity()->at(now()->subHours(1))->create(),
        'subject' => SuspiciousActivityEvent::factory()->externalDevice()->subject('SanDisk Ultra')->at(now()->subHours(2))->create(),
        'rule'    => SuspiciousActivityEvent::factory()->command(SuspiciousCommandRule::ReverseShell)->at(now()->subHours(3))->create(),
        'pattern' => SuspiciousActivityEvent::factory()->gitRemoteChanged()->subject('upstream')->at(now()->subHours(4))->create(),
    ]);

    expect(securityListedIds($owner, $organization, ['search' => $search]))->toBe([$events[$expected]->id]);
})->with([
    'person name'   => ['souza', 'person'],
    'device name'   => ['sandisk', 'subject'],
    'command rule'  => ['reverse shell', 'rule'],
    'pattern label' => ['git remote', 'pattern'],
]);

test('search treats percent and underscore as plain characters', function (): void {
    [$owner, $organization] = securityOwner();

    [$withUnderscore] = $organization->run(fn() => [
        SuspiciousActivityEvent::factory()->externalDevice()->subject('USB_KEY')->at(now()->subHours(1))->create(),
        SuspiciousActivityEvent::factory()->externalDevice()->subject('USBXKEY')->at(now()->subHours(2))->create(),
    ]);

    expect(securityListedIds($owner, $organization, ['search' => 'usb_']))->toBe([$withUnderscore->id])
        ->and(securityListedIds($owner, $organization, ['search' => '%']))->toBeEmpty();
});

test('events sort by each column with the newest first on ties', function (string $sort, string $direction, array $expected): void {
    [$owner, $organization] = securityOwner();
    $zoe                    = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy']);

    $events = $organization->run(fn() => [
        'zoeHigh' => SuspiciousActivityEvent::factory()->by($zoe)->externalDevice()->at(now()->subHours(1))->create(),
        'amyLow'  => SuspiciousActivityEvent::factory()->by($amy)->gitRemoteChanged()->dismissed($zoe)->at(now()->subHours(2))->create(),
        'amyHigh' => SuspiciousActivityEvent::factory()->by($amy)->artificialActivity()->reviewed($zoe)->at(now()->subHours(3))->create(),
    ]);

    expect(securityListedIds($owner, $organization, ['sort' => $sort, 'direction' => $direction]))
        ->toBe(array_map(fn(string $key) => $events[$key]->id, $expected));
})->with([
    'time ascending'      => ['time', 'asc', ['amyHigh', 'amyLow', 'zoeHigh']],
    'severity descending' => ['severity', 'desc', ['zoeHigh', 'amyHigh', 'amyLow']],
    'type ascending'      => ['type', 'asc', ['amyHigh', 'zoeHigh', 'amyLow']],
    'person ascending'    => ['person', 'asc', ['amyLow', 'amyHigh', 'zoeHigh']],
    'status descending'   => ['status', 'desc', ['amyHigh', 'zoeHigh', 'amyLow']],
]);

test('the person filter offers everyone with events, including people no longer in the organization', function (): void {
    [$owner, $organization] = securityOwner();
    $current                = activeMemberOf($organization);
    $current->update(['name' => 'Bea']);
    $removed = activeMemberOf($organization);
    $removed->update(['name' => 'Ada']);
    activeMemberOf($organization);

    $organization->run(function () use ($current, $removed): void {
        SuspiciousActivityEvent::factory()->by($current)->at(now()->subHour())->create();
        SuspiciousActivityEvent::factory()->by($removed)->at(now()->subDays(30))->create();
    });
    $organization->users()->detach($removed);

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('people', [
            ['value' => (string) $removed->id, 'label' => 'Ada'],
            ['value' => (string) $current->id, 'label' => 'Bea'],
        ]));
});

test('the person\'s day is the event date in that person\'s timezone', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);
    $member->update(['timezone' => 'America/Sao_Paulo']);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->by($member)->at(CarbonImmutable::parse('2026-11-20 02:00:00', 'UTC'))->create());

    expect(securityRow($owner, $organization, $event->id)['day'])->toBe(['member' => $member->id, 'date' => '2026-11-19']);
});

test('the person\'s day is not offered when the viewer cannot see that person\'s time', function (string $case): void {
    [$owner, $organization] = securityOwner();
    $admin                  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->forceFill(['current_organization_id' => $organization->id])->save();
    $removed = activeMemberOf($organization);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->by($case === 'owner' ? $owner : $removed)->at(now()->subHour())->create());

    if ($case === 'removed') {
        $organization->users()->detach($removed);
    }

    expect(securityRow($admin, $organization, $event->id)['day'])->toBeNull();
})->with([
    'an owner, whose time a workspace admin cannot see' => ['owner'],
    'a person who left the organization'                => ['removed'],
]);

test('the person\'s day is not offered to a role without team time access', function (): void {
    [$owner, $organization] = securityOwner();
    $member                 = activeMemberOf($organization);
    $role                   = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ViewSecurityEvents)->create());
    $reviewer               = User::factory()->create(['current_organization_id' => $organization->id, 'timezone' => 'UTC']);
    $organization->users()->attach($reviewer, ['role_id' => $role->id]);

    $event = $organization->run(fn() => SuspiciousActivityEvent::factory()->by($member)->at(now()->subHour())->create());

    expect(securityRow($reviewer, $organization, $event->id)['day'])->toBeNull();
});

test('a command with a rule Chronos does not know shows the rule the desktop app reported', function (): void {
    [$owner, $organization] = securityOwner();

    $event = $organization->run(function (): SuspiciousActivityEvent {
        $event = SuspiciousActivityEvent::factory()->suspiciousCommand()->at(now()->subHour())->create();
        SuspiciousActivityOccurrence::factory()->for($event, 'event')->create(['details' => ['rule' => 'brand_new_rule', 'command' => 'mystery --flag']]);

        return $event;
    });

    $row = securityRow($owner, $organization, $event->id);

    expect($row['title'])->toBe('Suspicious command')
        ->and($row['details'])->toBe([
            ['label' => 'Rule', 'value' => 'brand_new_rule'],
            ['label' => 'Command', 'value' => 'mystery --flag'],
        ]);
});

test('an owner whose role is missing the view security events permission still opens the security page', function (): void {
    [$owner, $organization] = securityOwner();

    overrideOrganizationPermission($organization, $owner, OrganizationPermission::ViewSecurityEvents, false);

    actingAs($owner)
        ->get(securityUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('security'));
});
