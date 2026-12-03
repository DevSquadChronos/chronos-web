<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('an approver cannot decide or list requests of another organization', function (): void {
    $orgA     = User::factory()->withOrganization()->create()->currentOrganization;
    $orgB     = User::factory()->withOrganization()->create()->currentOrganization;
    $approver = activeMemberOf($orgA, DefaultOrganizationRoles::MANAGER);
    $own      = $orgA->run(fn() => PtoRequest::factory()->create(['user_id' => activeMemberOf($orgA)->id]));
    $foreign  = $orgB->run(fn() => PtoRequest::factory()->create(['user_id' => activeMemberOf($orgB)->id]));
    $orgB->run(fn() => TimeEntry::factory()->pto()->forUser(activeMemberOf($orgB)->id)->create(['started_at' => now()->addDays(2)->setTime(12, 0)]));

    foreach (['timeOff.approve', 'timeOff.decline'] as $name) {
        actingAs($approver)->post(route($name, ['organization' => $orgA->slug, 'ptoRequest' => $foreign->id]))->assertNotFound();
    }

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $orgA->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('pending', 1)->where('pending.0.id', $own->id)->has('upcoming', 0));

    expect($orgB->run(fn() => $foreign->fresh()->status))->toBe(PtoRequestStatus::Pending);
});
