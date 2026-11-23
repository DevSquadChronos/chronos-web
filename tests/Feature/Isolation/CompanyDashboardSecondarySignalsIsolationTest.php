<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

test('an admin cannot read another organization manual-time users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.manual-time.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertNotFound();
});

test('an admin cannot read another organization external-device users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.external-devices.users', ['organization' => $b->slug, 'period' => 'month']))
        ->assertNotFound();
});
