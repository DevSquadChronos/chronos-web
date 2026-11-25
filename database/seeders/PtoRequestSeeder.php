<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\PtoRequestStatus;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PtoRequestSeeder extends Seeder
{
    private const int MEMBERS_PER_ORGANIZATION = 3;

    private const int HOURS_OFF = 8;

    private const string START_TIME = '09:00';

    public function run(): void
    {
        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->get();

        foreach ($organizations as $organization) {
            $this->seedOrganization($organization);
        }
    }

    private function seedOrganization(Organization $organization): void
    {
        /** @var Collection<int, int> $memberIds */
        $memberIds = $organization->users()->pluck('users.id');

        if ($memberIds->count() < 2) {
            return;
        }

        $approverId = $memberIds->first();
        $requesters = $memberIds->slice(1)->take(self::MEMBERS_PER_ORGANIZATION)->values();

        $organization->run(fn() => DB::transaction(function () use ($requesters, $approverId): void {
            foreach ($requesters as $index => $requesterId) {
                $this->seedRequester($requesterId, $approverId, $index);
            }
        }));
    }

    private function seedRequester(int $userId, int $approverId, int $index): void
    {
        $upcoming = $this->weekday(2 + $index * 3);

        if ($this->isTaken($userId, $upcoming)) {
            return;
        }

        PtoRequest::factory()->create([
            'user_id' => $userId,
            'date'    => $upcoming->toDateString(),
        ]);

        $approvedDay = $this->weekday(10 + $index * 3);

        if (!$this->isTaken($userId, $approvedDay)) {
            $entry = TimeEntry::factory()->pto()->forUser($userId)->create([
                'started_at' => $approvedDay->setTimeFromTimeString(self::START_TIME),
                'ended_at'   => $approvedDay->setTimeFromTimeString(self::START_TIME)->addHours(self::HOURS_OFF),
            ]);

            PtoRequest::factory()->approved()->create([
                'user_id'       => $userId,
                'date'          => $approvedDay->toDateString(),
                'decided_by'    => $approverId,
                'time_entry_id' => $entry->id,
            ]);
        }

        PtoRequest::factory()->declined()->create([
            'user_id'    => $userId,
            'date'       => $this->weekday(-5 - $index * 3)->toDateString(),
            'decided_by' => $approverId,
        ]);
    }

    /** The first weekday on or after today plus $offset days (before it for a negative offset). */
    private function weekday(int $offset): CarbonImmutable
    {
        $day = CarbonImmutable::today()->addDays($offset);

        while ($day->isWeekend()) {
            $day = $offset < 0 ? $day->subDay() : $day->addDay();
        }

        return $day;
    }

    private function isTaken(int $userId, CarbonImmutable $day): bool
    {
        return PtoRequest::query()->where('user_id', $userId)->where('date', $day->toDateString())
            ->whereIn('status', [PtoRequestStatus::Pending, PtoRequestStatus::Approved])->exists()
            || TimeEntry::query()->pto()->where('user_id', $userId)
                ->whereBetween('started_at', [$day->startOfDay()->subDay(), $day->endOfDay()->addDay()])->exists();
    }
}
