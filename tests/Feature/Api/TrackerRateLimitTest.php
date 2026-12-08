<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

beforeEach(function (): void {
    config([
        'services.chronos_app.rate_limits.read' => 3,
        'services.chronos_app.rate_limits.sync' => 2,
    ]);

    $this->organization = Organization::factory()->create();

    $this->member = User::factory()->create();

    $this->organization->users()->attach($this->member, [
        'role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
    ]);
});

test('tracker reads are throttled at the configured read limit', function (): void {
    $headers = tokenHeaderFor($this->member);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->withHeaders($headers)->getJson('/api/organizations')->assertOk();
    }

    $this->withHeaders($headers)->getJson('/api/organizations')->assertTooManyRequests();
});

test('tracker sync writes are throttled at the configured sync limit', function (): void {
    $headers = tokenHeaderFor($this->member);
    $url     = "/api/organizations/{$this->organization->slug}/tracking/sessions";

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $this->withHeaders($headers)->postJson($url)->assertUnprocessable();
    }

    $this->withHeaders($headers)->postJson($url)->assertTooManyRequests();
});

test('usb device uploads share the tracker sync limit', function (): void {
    $headers = tokenHeaderFor($this->member);

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $this->withHeaders($headers)
            ->postJson("/api/organizations/{$this->organization->slug}/usb-device-events")
            ->assertUnprocessable();
    }

    $this->withHeaders($headers)
        ->postJson("/api/organizations/{$this->organization->slug}/usb-device-events/client-event-id/files")
        ->assertTooManyRequests();
});

test('exhausting the sync limit does not block tracker reads', function (): void {
    $headers = tokenHeaderFor($this->member);
    $url     = "/api/organizations/{$this->organization->slug}/tracking/sessions";

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->withHeaders($headers)->postJson($url);
    }

    $this->withHeaders($headers)->postJson($url)->assertTooManyRequests();
    $this->withHeaders($headers)->getJson('/api/organizations')->assertOk();
});

test('exhausting the read limit does not block tracker sync writes', function (): void {
    $headers = tokenHeaderFor($this->member);

    for ($attempt = 1; $attempt <= 4; $attempt++) {
        $this->withHeaders($headers)->getJson('/api/organizations');
    }

    $this->withHeaders($headers)->getJson('/api/organizations')->assertTooManyRequests();
    $this->withHeaders($headers)
        ->postJson("/api/organizations/{$this->organization->slug}/tracking/sessions")
        ->assertUnprocessable();
});

test('each member has their own tracker limit', function (): void {
    $teammate = User::factory()->create();

    $this->organization->users()->attach($teammate, [
        'role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
    ]);

    for ($attempt = 1; $attempt <= 4; $attempt++) {
        $this->withHeaders(tokenHeaderFor($this->member))->getJson('/api/organizations');
    }

    $this->withHeaders(tokenHeaderFor($teammate))->getJson('/api/organizations')->assertOk();
});

test('the default tracker limits allow 120 reads and 300 sync writes per minute', function (): void {
    expect(config('services.chronos_app.rate_limits'))->toBe(['read' => 3, 'sync' => 2]);

    $defaults = require config_path('services.php');

    expect($defaults['chronos_app']['rate_limits'])->toBe(['read' => 120, 'sync' => 300]);
});
