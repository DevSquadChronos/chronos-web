<?php

declare(strict_types = 1);

use App\Models\AppUsage;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Queue;

/** @return array{captured_at: string, entries: array<int, array{kind: string, identifier: string, seconds: int}>} */
function isolationUsageReport(): array
{
    return [
        'captured_at' => '2026-11-10T14:00:00+00:00',
        'entries'     => [['kind' => 'website', 'identifier' => 'github.com', 'seconds' => 45]],
    ];
}

test('usage is recorded only in the organization it was sent to', function (): void {
    $first   = Organization::factory()->create();
    $second  = Organization::factory()->create();
    $member  = activeMemberOf($first);
    $session = $first->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create());

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/$first->slug/tracking/sessions/$session->client_session_id/app-usage", isolationUsageReport())
        ->assertAccepted();

    $first->run(fn() => expect(AppUsage::query()->count())->toBe(1));
    $second->run(fn() => expect(AppUsage::query()->count())->toBe(0));
});

test('another organization cannot receive usage for a session it does not own', function (): void {
    Queue::fake();

    $first    = Organization::factory()->create();
    $second   = Organization::factory()->create();
    $member   = activeMemberOf($first);
    $clientId = str()->uuid()->toString();

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $first->run(fn() => TrackingSession::factory()->startedBy($member)->create(['client_session_id' => $clientId]));

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/$second->slug/tracking/sessions/$clientId/app-usage", isolationUsageReport())
        ->assertNotFound();

    $second->run(fn() => expect(TrackingSubmission::query()->count())->toBe(0)->and(AppUsage::query()->count())->toBe(0));
    $first->run(fn() => expect(AppUsage::query()->count())->toBe(0));
});
