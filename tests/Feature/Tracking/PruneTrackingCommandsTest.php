<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TrackingCommand;
use App\Models\User;
use Carbon\CarbonImmutable;

test('timer commands older than a day are pruned in every organization and newer ones are kept', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00.500', 'UTC'));

    $organizations = [Organization::factory()->create(), Organization::factory()->create()];
    $kept          = [];

    foreach ($organizations as $organization) {
        $user = User::factory()->create();

        $organization->run(fn() => TrackingCommand::factory()->claimed()->create(['user_id' => $user->id, 'created_at' => now()->subDays(2)]));
        $organization->run(fn() => TrackingCommand::factory()->create(['user_id' => $user->id, 'created_at' => now()->subDay()->subMilliseconds(300)]));
        $kept[] = $organization->run(fn() => TrackingCommand::factory()->create(['user_id' => $user->id, 'created_at' => now()->subDay()->addMillisecond()])->id);
    }

    $this->artisan('tracking-commands:prune')->assertSuccessful();

    expect(TrackingCommand::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->all())->toBe($kept);
});
