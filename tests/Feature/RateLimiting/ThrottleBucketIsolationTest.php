<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->freezeTime();
});

test('reaching the limit on one area does not throttle an unrelated area, and each route keeps its own limit', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $exportUrl = route('dashboard.export', ['organization' => $organization->slug]);

    // Exhaust the "exports" bucket (limit 10/min).
    foreach (range(1, 10) as $ignored) {
        actingAs($owner)->get($exportUrl);
    }

    // The same bucket is now exhausted -> the route enforces its own limit.
    actingAs($owner)->get($exportUrl)->assertStatus(429);

    // A route in a different area ("integrations") must not share that counter.
    $otherArea = actingAs($owner)->post(route('integrations.jira.sync', ['organization' => $organization->slug]));

    expect($otherArea->status())->not->toBe(429);
});
