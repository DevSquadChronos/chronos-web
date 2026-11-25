<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\PtoRequestStatus;
use App\Events\PtoRequested;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a list of local days into one Pending request, all or nothing. The days are stored
 * one row each, sharing a batch id, and are decided as a whole.
 *
 * Day policy: a day before the member's local today is refused, time off is requested
 * ahead of time. The future stops one year after the member's local today, a guard
 * against typos. Days that expect no working hours
 * (weekends) are skipped so a period can span them without adding hours; a selection
 * holding only such days is refused. A day is refused when it already has a Pending or
 * Approved request, or already has a PTO time entry on that local day. Declined and
 * Cancelled requests never block a new one. A single day may ask for part of its
 * expected hours instead of all of them.
 * The lock closes the race between two submissions by the same member.
 */
class RequestPto
{
    private const int LOCK_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private readonly ResolveExpectedDaySeconds $resolveExpectedDaySeconds,
        private readonly NotifyPtoApprovers $notifyApprovers,
    ) {}

    /**
     * @param non-empty-list<string> $dates distinct `Y-m-d` local days
     * @param float|null $hours part of a single day to take off, null for the whole day
     *
     * @return Collection<int, PtoRequest>
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization, User $member, array $dates, ?float $hours = null): Collection
    {
        $context = ['organization_id' => $organization->id, 'user_id' => $member->id, 'dates' => $dates];

        return Cache::lock("pto-request:{$organization->id}:{$member->id}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($organization, $member, $dates, $hours, $context): Collection {
                $days     = array_map(fn(string $date): CarbonImmutable => CarbonImmutable::parse($date, 'UTC'), $dates);
                $expected = array_map(fn(CarbonImmutable $day): int => $this->resolveExpectedDaySeconds->handle($organization, $member, $day), $days);

                $working = array_keys(array_filter($expected, fn(int $seconds): bool => $seconds > 0));

                if ($working === []) {
                    $errors = ['dates' => __('No working hours are expected on the selected days, so there is nothing to take off.')];

                    Log::info('PTO request refused', [...$context, 'errors' => $errors]);

                    throw ValidationException::withMessages($errors);
                }

                $dates    = array_map(fn(int $index): string => $dates[$index], $working);
                $days     = array_map(fn(int $index): CarbonImmutable => $days[$index], $working);
                $expected = array_map(fn(int $index): int => $expected[$index], $working);

                $errors = $this->errorsFor($member, $dates, $days, $expected);

                if ($hours !== null && $errors === []) {
                    $seconds = (int) round($hours * 3600);

                    if ($seconds > $expected[0]) {
                        $errors['hours'] = __('You can take at most :hours hours off on :day.', [
                            'hours' => round($expected[0] / 3600, 2),
                            'day'   => $days[0]->isoFormat('ddd, MMM D, YYYY'),
                        ]);
                    } else {
                        $expected[0] = $seconds;
                    }
                }

                if ($errors !== []) {
                    Log::info('PTO request refused', [...$context, 'errors' => $errors]);

                    throw ValidationException::withMessages($errors);
                }

                $batchId = (string) Str::uuid();

                $requests = DB::transaction(function () use ($member, $dates, $expected, $batchId): Collection {
                    $created = collect($dates)->map(fn(string $date, int $index): PtoRequest => PtoRequest::query()->create([
                        'user_id'          => $member->id,
                        'batch_id'         => $batchId,
                        'date'             => $date,
                        'expected_seconds' => $expected[$index],
                        'status'           => PtoRequestStatus::Pending,
                    ]));

                    $created->each(fn(PtoRequest $request) => PtoRequested::dispatch($request));

                    return $created;
                });

                $this->notifyApprovers->handle($organization, $member, $requests);

                Log::info('PTO requested', [...$context, 'request_ids' => $requests->pluck('id')->all()]);

                return $requests;
            });
    }

    /**
     * @param non-empty-list<string> $dates
     * @param list<CarbonImmutable> $days
     * @param list<int> $expected
     *
     * @return array<string, array<mixed>|string>
     */
    private function errorsFor(User $member, array $dates, array $days, array $expected): array
    {
        $timezone  = $member->resolvedTimezone();
        $today     = CarbonImmutable::now($timezone)->startOfDay();
        $horizon   = $today->addYear();
        $requested = $this->liveRequestDates($member, $dates);
        $ptoDays   = $this->ptoDates($member, $dates, $timezone);
        $errors    = [];

        foreach ($days as $index => $day) {
            $label = $day->isoFormat('ddd, MMM D, YYYY');

            $message = match (true) {
                $day->toDateString() < $today->toDateString()   => __(':day is in the past.', ['day' => $label]),
                $day->toDateString() > $horizon->toDateString() => __(':day is more than a year away.', ['day' => $label]),
                in_array($dates[$index], $requested, true)      => __('You already requested :day off.', ['day' => $label]),
                in_array($dates[$index], $ptoDays, true)        => __(':day is already recorded as time off.', ['day' => $label]),
                default                                         => null,
            };

            if ($message !== null) {
                $errors["dates.{$index}"] = $message;
            }
        }

        return $errors;
    }

    /**
     * @param non-empty-list<string> $dates
     *
     * @return array<int, string>
     */
    private function liveRequestDates(User $member, array $dates): array
    {
        return PtoRequest::query()
            ->where('user_id', $member->id)
            ->whereIn('date', $dates)
            ->live()
            ->get()
            ->map(fn(PtoRequest $request): string => $request->date->toDateString())
            ->values()
            ->all();
    }

    /**
     * Local days (member timezone) that already hold a PTO time entry.
     *
     * @param non-empty-list<string> $dates
     *
     * @return array<int, string>
     */
    private function ptoDates(User $member, array $dates, string $timezone): array
    {
        $first = CarbonImmutable::parse(min($dates), $timezone)->startOfDay()->utc();
        $last  = CarbonImmutable::parse(max($dates), $timezone)->addDay()->startOfDay()->utc();

        return TimeEntry::query()
            ->forPeopleBetween([$member->id], $first, $last)
            ->pto()
            ->pluck('started_at')
            ->map(fn($startedAt): string => CarbonImmutable::parse($startedAt)->setTimezone($timezone)->toDateString())
            ->unique()
            ->values()
            ->all();
    }
}
