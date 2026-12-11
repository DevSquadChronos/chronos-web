<?php

declare(strict_types = 1);

use App\Actions\Alerts\EvaluateAlerts as EvaluateAlertsAction;
use App\Events\AlertNotification;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\artisan;

test('the scheduled command evaluates active alerts and dispatches notifications', function (): void {
    [$organization, $member] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    artisan('alerts:evaluate')->assertSuccessful();

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->organizationSlug === $organization->slug);
});

test('a failing organization is logged and does not stop the sweep', function (): void {
    User::factory()->withOrganization()->create();
    User::factory()->withOrganization()->create();

    Log::spy();

    $calls  = 0;
    $action = Mockery::mock(EvaluateAlertsAction::class);
    $action->shouldReceive('handle')->andReturnUsing(function () use (&$calls): int {
        $calls++;

        if ($calls === 1) {
            throw new RuntimeException('boom');
        }

        return 0;
    });
    app()->instance(EvaluateAlertsAction::class, $action);

    artisan('alerts:evaluate')->assertSuccessful();

    expect($calls)->toBe(2);

    Log::shouldHaveReceived('error')
        ->withArgs(fn(string $message): bool => str_contains($message, 'failed for organization'))
        ->once();
});
