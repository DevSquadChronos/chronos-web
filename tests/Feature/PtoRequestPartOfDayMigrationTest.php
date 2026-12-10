<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Support\Str;

function runPartOfDayBackfill(): void
{
    (require database_path('migrations/2026_12_08_150000_add_part_of_day_and_decision_reason_to_pto_requests_table.php'))->backfillPartOfDay();
}

/** @param list<string> $dates */
function existingPtoRequest(Organization $organization, User $member, int $seconds, array $dates = ['2026-12-07'], bool $batched = true): PtoRequest
{
    $batchId = $batched ? (string) Str::uuid() : null;

    return $organization->run(fn(): PtoRequest => collect($dates)
        ->map(fn(string $date): PtoRequest => PtoRequest::factory()->create(['user_id' => $member->id, 'batch_id' => $batchId, 'date' => $date, 'expected_seconds' => $seconds]))
        ->first());
}

test('single-day requests shorter than the member\'s day become part of a day, and full days or periods do not', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);
    $member     = activeMemberOf($organization);
    $partTimer  = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($partTimer->id, ['expected_weekly_hours' => 20]);

    $partOfDay        = existingPtoRequest($organization, $member, 3 * 3600);
    $partOfDayNoBatch = existingPtoRequest($organization, $member, 3 * 3600, ['2026-12-08'], batched: false);
    $fullDay          = existingPtoRequest($organization, $member, 8 * 3600, ['2026-12-09']);
    $period           = existingPtoRequest($organization, $member, 3 * 3600, ['2026-12-14', '2026-12-15']);
    $partTimerFullDay = existingPtoRequest($organization, $partTimer, 4 * 3600);
    $partTimerPart    = existingPtoRequest($organization, $partTimer, 3 * 3600, ['2026-12-08']);

    runPartOfDayBackfill();

    $organization->run(function () use ($partOfDay, $partOfDayNoBatch, $fullDay, $period, $partTimerFullDay, $partTimerPart): void {
        expect($partOfDay->fresh()->part_of_day)->toBeTrue()
            ->and($partOfDayNoBatch->fresh()->part_of_day)->toBeTrue()
            ->and($fullDay->fresh()->part_of_day)->toBeFalse()
            ->and($period->fresh()->part_of_day)->toBeFalse()
            ->and($partTimerFullDay->fresh()->part_of_day)->toBeFalse()
            ->and($partTimerPart->fresh()->part_of_day)->toBeTrue();
    });
});
