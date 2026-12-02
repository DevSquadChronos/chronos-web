<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\TimeEntry;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an approver sees pending, upcoming and declined requests with requester names', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => now()->addDays(3)->toDateString()]);
        $entry = TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->addDays(5)->setTime(12, 0), 'ended_at' => now()->addDays(5)->setTime(20, 0)]);
        PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => now()->addDays(5)->toDateString(), 'time_entry_id' => $entry->id]);
        PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => now()->subDays(5)->toDateString()]);
        PtoRequest::factory()->declined()->create(['user_id' => $requester->id]);
        PtoRequest::factory()->cancelled()->create(['user_id' => $requester->id]);
    });

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time-off/approvals')
            ->has('pending', 1)
            ->where('pending.0.requester.name', $requester->name)
            ->where('pending.0.canDecline', true)
            ->has('upcoming', 1)
            ->where('upcoming.0.person.name', $requester->name)
            ->where('upcoming.0.date', now()->addDays(5)->toDateString())
            ->has('declined', 1)
            ->where('declined.0.canApprove', true)
            ->where('declined.0.canDecline', false));
});

test('upcoming time off lists integration pto without a request and skips past days', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->addDays(2)->setTime(12, 0), 'ended_at' => now()->addDays(2)->setTime(20, 0)]);
        TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->subDays(2)->setTime(12, 0)]);
    });

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('upcoming', 1)
            ->where('upcoming.0.person.id', $requester->id)
            ->where('upcoming.0.date', now()->addDays(2)->toDateString())
            ->where('upcoming.0.seconds', 8 * 3600));
});

test('a day off that came from an approved request is listed once', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        $entry = TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->addDays(3)->setTime(12, 0)]);
        PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => now()->addDays(3)->toDateString(), 'time_entry_id' => $entry->id]);
    });

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('upcoming', 1));
});

test('a member without the approve permission cannot open the approvals page', function (): void {
    [$organization, , $requester] = approvalFixture();

    actingAs($requester)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))->assertForbidden();
});

test('an approver cannot approve or decline their own request from the list', function (): void {
    [$organization, $approver] = approvalFixture();
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $approver->id]));

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('pending.0.canApprove', false)->where('pending.0.canDecline', false));
});

test('the approvals page runs the same queries however many requesters are listed', function (): void {
    [$organization, $approver] = approvalFixture();
    $url                       = route('timeOff.approvals.index', ['organization' => $organization->slug]);
    $count                     = function () use ($approver, $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        actingAs($approver)->get($url)->assertOk();

        return count(DB::getQueryLog());
    };

    $organization->run(function () use ($organization): void {
        $member = activeMemberOf($organization);
        PtoRequest::factory()->create(['user_id' => $member->id]);
        TimeEntry::factory()->pto()->forUser($member->id)->create(['started_at' => now()->addDays(2)->setTime(12, 0)]);
    });
    $count(); // the first request also pays one-off session and organization setup
    $one = $count();

    $organization->run(function () use ($organization): void {
        foreach (range(1, 4) as $ignored) {
            $member = activeMemberOf($organization);
            PtoRequest::factory()->create(['user_id' => $member->id]);
            TimeEntry::factory()->pto()->forUser($member->id)->create(['started_at' => now()->addDays(2)->setTime(12, 0)]);
        }
    });

    expect($count())->toBe($one);
});

test('upcoming time off still lists future days when many past days off precede them', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        foreach (range(1, 105) as $_) {
            TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->subDay()->setTime(12, 0), 'ended_at' => now()->subDay()->setTime(20, 0)]);
        }
        TimeEntry::factory()->pto()->forUser($requester->id)->create(['started_at' => now()->addDays(4)->setTime(12, 0), 'ended_at' => now()->addDays(4)->setTime(20, 0)]);
    });

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('upcoming', 1)
            ->where('upcoming.0.date', now()->addDays(4)->toDateString()));
});
