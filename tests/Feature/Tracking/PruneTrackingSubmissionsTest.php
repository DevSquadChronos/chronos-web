<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TrackingSubmission;

test('old processed and failed submissions are pruned and the rest is kept', function () {
    $organization = Organization::factory()->create();

    $kept = $organization->run(function (): array {
        TrackingSubmission::factory()->processed()->create(['processed_at' => now()->subDays(8)]);
        TrackingSubmission::factory()->failed()->create(['updated_at' => now()->subDays(31)]);

        return [
            TrackingSubmission::factory()->processed()->create(['processed_at' => now()->subDays(6)])->id,
            TrackingSubmission::factory()->failed()->create(['updated_at' => now()->subDays(10)])->id,
            TrackingSubmission::factory()->pending()->create(['created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60)])->id,
        ];
    });

    $this->artisan('model:prune', ['--model' => [TrackingSubmission::class]])->assertSuccessful();

    $remaining = $organization->run(fn() => TrackingSubmission::query()->orderBy('id')->pluck('id')->all());

    expect($remaining)->toBe($kept);
});
