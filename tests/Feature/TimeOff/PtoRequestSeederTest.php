<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use Database\Seeders\PtoRequestSeeder;

test('the seeder creates pending, approved and declined requests with a linked pto entry', function (): void {
    [$organization] = approvalFixture();

    $this->seed(PtoRequestSeeder::class);

    $organization->run(function (): void {
        $approved = PtoRequest::query()->where('status', PtoRequestStatus::Approved)->first();

        expect(PtoRequest::query()->where('status', PtoRequestStatus::Pending)->exists())->toBeTrue()
            ->and(PtoRequest::query()->where('status', PtoRequestStatus::Declined)->exists())->toBeTrue()
            ->and($approved)->not->toBeNull()
            ->and(TimeEntry::query()->pto()->findOrFail($approved->time_entry_id)->user_id)->toBe($approved->user_id);
    });
});
