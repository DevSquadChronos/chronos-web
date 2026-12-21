<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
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
    $orgB->run(fn() => PtoRequest::factory()->approved()->create(['user_id' => activeMemberOf($orgB)->id]));

    foreach (['timeOff.approve', 'timeOff.decline'] as $name) {
        actingAs($approver)->post(route($name, ['organization' => $orgA->slug, 'ptoRequest' => $foreign->id]))->assertNotFound();
    }

    actingAs($approver)->get(route('timeOff.approvals.index', ['organization' => $orgA->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('approvalsCount', 1)
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded
                ->has('toApprove', 1)
                ->where('toApprove.0.id', $own->id)
                ->has('approved', 0)));

    expect($orgB->run(fn() => $foreign->fresh()->status))->toBe(PtoRequestStatus::Pending);
});
