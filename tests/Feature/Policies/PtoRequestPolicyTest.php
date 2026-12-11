<?php

declare(strict_types = 1);

use App\Models\PtoRequest;

test('the requester cancels a pending request inside the organization but not without a current organization', function (): void {
    [$organization, , $requester] = approvalFixture();

    $request = $organization->run(fn() => PtoRequest::factory()->pending()->create(['user_id' => $requester->id]));

    expect($organization->run(fn() => $requester->can('cancel', $request)))->toBeTrue()
        ->and($requester->can('cancel', $request))->toBeFalse();
});

test('an approver decides a pending request inside the organization but not without a current organization', function (): void {
    [$organization, $approver, $requester] = approvalFixture();

    $request = $organization->run(fn() => PtoRequest::factory()->pending()->create(['user_id' => $requester->id]));

    expect($organization->run(fn() => $approver->can('approve', $request) && $approver->can('decline', $request)))->toBeTrue()
        ->and($approver->can('approve', $request))->toBeFalse()
        ->and($approver->can('decline', $request))->toBeFalse();
});
