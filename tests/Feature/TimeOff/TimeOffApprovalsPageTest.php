<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function approvalsUrl(App\Models\Organization $organization): string
{
    return route('timeOff.approvals.index', ['organization' => $organization->slug]);
}

/** @return array<string, string> the headers of the partial reload that resolves both lists */
function approvalsListsHeaders(): array
{
    return [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Data'      => 'toApprove,approved',
        'X-Inertia-Partial-Component' => 'time-off/approvals',
    ];
}

test('an approver sees requests to approve and approved requests with who approved them and when', function (): void {
    $this->freezeSecond();
    [$organization, $approver, $requester] = approvalFixture();
    $decider                               = activeMemberOf($organization);
    $organization->run(function () use ($requester, $decider): void {
        PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => now()->addDays(3)->toDateString()]);
        PtoRequest::factory()->approved()->create([
            'user_id'    => $requester->id,
            'date'       => now()->addDays(5)->toDateString(),
            'decided_by' => $decider->id,
            'decided_at' => now()->subDay(),
        ]);
        PtoRequest::factory()->declined('Busy week')->create(['user_id' => $requester->id]);
        PtoRequest::factory()->cancelled()->create(['user_id' => $requester->id]);
    });

    actingAs($approver)->get(approvalsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time-off/approvals')
            ->where('approvalsCount', 1)
            ->missing('toApprove')
            ->missing('approved')
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded
                ->has('toApprove', 1)
                ->where('toApprove.0.requester.name', $requester->name)
                ->where('toApprove.0.canApprove', true)
                ->where('toApprove.0.canDecline', true)
                ->has('approved', 1)
                ->where('approved.0.date', now()->addDays(5)->toDateString())
                ->where('approved.0.approver.name', $decider->name)
                ->where('approved.0.decidedAt', now()->subDay()->toIso8601String())));
});

test('the rejection reason never reaches the approvals page', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => now()->addDays(3)->toDateString(), 'decision_reason' => 'Sprint review that morning']);
        PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => now()->addDays(5)->toDateString(), 'decision_reason' => 'Sprint review that morning']);
    });

    $response = actingAs($approver)->get(approvalsUrl($organization), approvalsListsHeaders())->assertOk();

    expect($response->json('props.toApprove'))->toHaveCount(1)
        ->and($response->json('props.approved'))->toHaveCount(1)
        ->and($response->json('props.toApprove.0'))->not->toHaveKey('reason')
        ->and($response->json('props.approved.0'))->not->toHaveKey('reason')
        ->and($response->getContent())->not->toContain('Sprint review that morning');
});

test('approvers see whether a request is a part of a day', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        PtoRequest::factory()->partOfDay(3)->create(['user_id' => $requester->id, 'date' => '2027-01-04']);
        PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2027-01-05']);
        PtoRequest::factory()->approved()->partOfDay(5)->create(['user_id' => $requester->id, 'date' => '2027-01-06']);
    });

    $response = actingAs($approver)->get(approvalsUrl($organization), approvalsListsHeaders())->assertOk();

    expect(collect($response->json('props.toApprove'))->pluck('partOfDay', 'date')->all())->toBe(['2027-01-04' => true, '2027-01-05' => false])
        ->and($response->json('props.approved.0.partOfDay'))->toBeTrue();
});

test('a period is listed once, with its first and last day, and the approved list is newest first', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        $batch = (string) Str::uuid();

        foreach (['2027-01-04', '2027-01-05', '2027-01-06'] as $date) {
            PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'batch_id' => $batch, 'date' => $date]);
        }
        PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => '2026-12-20']);
    });

    actingAs($approver)->get(approvalsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->loadDeferredProps(fn(Assert $reloaded) => $reloaded
            ->has('approved', 2)
            ->where('approved.0.date', '2027-01-04')
            ->where('approved.0.endDate', '2027-01-06')
            ->where('approved.0.dayCount', 3)
            ->where('approved.0.expectedSeconds', 3 * 8 * 3600)
            ->where('approved.1.date', '2026-12-20')));
});

test('an approver never sees their own request in To approve, nor counts it', function (): void {
    [$organization, $approver] = approvalFixture();
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $approver->id]));

    actingAs($approver)->get(approvalsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('approvalsCount', 0)
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded->has('toApprove', 0)));
});

test('the count shows periods, not days', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->run(function () use ($requester): void {
        $batch = (string) Str::uuid();

        foreach (['2027-01-04', '2027-01-05'] as $date) {
            PtoRequest::factory()->create(['user_id' => $requester->id, 'batch_id' => $batch, 'date' => $date]);
        }
        PtoRequest::factory()->create(['user_id' => $requester->id, 'batch_id' => null, 'date' => '2027-01-11']);
    });

    actingAs($approver)->get(approvalsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('approvalsCount', 2));
});

test('a member without the approve permission cannot open the approvals page', function (): void {
    [$organization, , $requester] = approvalFixture();

    actingAs($requester)->get(approvalsUrl($organization))->assertForbidden();
});

test('the approvals lists run the same queries however many requesters are listed', function (): void {
    [$organization, $approver] = approvalFixture();
    $count                     = function () use ($approver, $organization): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        actingAs($approver)->get(approvalsUrl($organization), approvalsListsHeaders())->assertOk();

        return count(DB::getQueryLog());
    };
    $seed = function () use ($organization): void {
        $organization->run(function () use ($organization): void {
            $member  = activeMemberOf($organization);
            $decider = User::factory()->create();
            PtoRequest::factory()->create(['user_id' => $member->id]);
            PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'decided_by' => $decider->id]);
        });
    };

    $seed();
    $count();
    $one = $count();

    foreach (range(1, 4) as $ignored) {
        $seed();
    }

    expect($count())->toBe($one);
});
