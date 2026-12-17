<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\PtoRequestApproved;
use App\Notifications\PtoRequestDeclined;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** The dates these tests request are fixed, so the clock stays before them. */
beforeEach(fn() => $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00')));

const PERIOD_BATCH = '0b6f2c34-7d1a-4e3b-9c55-3f1d2a8e9b10';

/** @return array{Organization, User, User, list<PtoRequest>} organization, approver, requester, the three days of one period */
function periodFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $approver     = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $requester    = activeMemberOf($organization);

    $days = $organization->run(fn() => collect(['2026-12-07', '2026-12-08', '2026-12-09'])
        ->map(fn(string $date): PtoRequest => PtoRequest::factory()->create([
            'user_id' => $requester->id, 'batch_id' => PERIOD_BATCH, 'date' => $date, 'expected_seconds' => 8 * 3600,
        ]))
        ->all());

    return [$organization, $approver, $requester, $days];
}

/** @param list<PtoRequest> $days */
function statusesOf(Organization $organization, array $days): array
{
    return $organization->run(fn() => PtoRequest::query()->whereIn('id', array_column($days, 'id'))->orderBy('date')->pluck('status')->all());
}

test('days submitted together share one batch', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);
    $member = activeMemberOf($organization);

    actingAs($member)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => ['2026-12-07', '2026-12-08']])
        ->assertSessionHasNoErrors();

    $batches = $organization->run(fn() => PtoRequest::query()->where('user_id', $member->id)->pluck('batch_id')->unique());

    expect($batches)->toHaveCount(1)->and($batches->first())->not->toBeNull();
});

test('approving one day approves the whole period and notifies once', function (): void {
    Notification::fake();
    [$organization, $approver, $requester, $days] = periodFixture();

    actingAs($approver)->post(route('timeOff.approve', ['organization' => $organization->slug, 'ptoRequest' => $days[1]->id]))->assertRedirect();

    expect(statusesOf($organization, $days))->each->toBe(PtoRequestStatus::Approved)
        ->and($organization->run(fn() => TimeEntry::query()->where('user_id', $requester->id)->count()))->toBe(3);

    Notification::assertSentToTimes($requester, PtoRequestApproved::class, 1);
});

test('an approval blocked on one day leaves the whole period pending', function (): void {
    [$organization, $approver, $requester, $days] = periodFixture();
    $organization->run(fn() => PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => '2026-12-09']));

    actingAs($approver)->post(route('timeOff.approve', ['organization' => $organization->slug, 'ptoRequest' => $days[0]->id]))
        ->assertSessionHasErrors('request');

    expect(statusesOf($organization, $days))->each->toBe(PtoRequestStatus::Pending);
});

test('declining one day declines the whole period and notifies once', function (): void {
    Notification::fake();
    [$organization, $approver, $requester, $days] = periodFixture();

    actingAs($approver)->post(route('timeOff.decline', ['organization' => $organization->slug, 'ptoRequest' => $days[2]->id]))->assertRedirect();

    expect(statusesOf($organization, $days))->each->toBe(PtoRequestStatus::Declined);

    Notification::assertSentToTimes($requester, PtoRequestDeclined::class, 1);
});

test('cancelling one day cancels the whole period', function (): void {
    [$organization, , $requester, $days] = periodFixture();

    actingAs($requester)->post(route('timeOff.cancel', ['organization' => $organization->slug, 'ptoRequest' => $days[0]->id]))->assertRedirect();

    expect(statusesOf($organization, $days))->each->toBe(PtoRequestStatus::Cancelled);
});

test('a period is one row on both pages, with its range and total hours', function (): void {
    [$organization, $approver, $requester] = periodFixture();
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-21']));

    actingAs($requester)->get(route('timeOff.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(fn(Assert $reloaded) => $reloaded
            ->has('requests', 2)
            ->where('requests.1.date', '2026-12-07')
            ->where('requests.1.endDate', '2026-12-09')
            ->where('requests.1.dayCount', 3)
            ->where('requests.1.expectedSeconds', 24 * 3600)));

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('approvalsCount', 2)
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded
                ->has('toApprove', 2)
                ->where('toApprove.0.dayCount', 3)
                ->where('toApprove.0.endDate', '2026-12-09')));
});
