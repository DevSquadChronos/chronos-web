<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->freezeTime();
});

test('reaching the limit on one area does not throttle an unrelated area', function (): void {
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

test('a higher-limit route does not use up the counter of a lower-limit route in the same area', function (): void {
    $user = User::factory()->create();

    // Email notifications allow 30/min; the avatar routes in the same area allow 10/min.
    foreach (range(1, 10) as $ignored) {
        actingAs($user)->patch(route('email-notifications.update'));
    }

    $avatarResponse = actingAs($user)->delete(route('profile.avatar.destroy'));

    expect($avatarResponse->status())->not->toBe(429);
});
