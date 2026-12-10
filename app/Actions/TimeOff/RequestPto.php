<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\PtoRequestStatus;
use App\Events\PtoRequested;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DateFormat;
use App\Support\PtoHours;
use App\Support\PtoMemberLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a list of local days into one Pending request, all or nothing. The days are stored
 * one row each, sharing a batch id, and are decided as a whole.
 *
 * Day policy: a day before the organization's local today is refused, time off is requested
 * ahead of time. The future stops one year after the organization's local today, a guard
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
    public function __construct(
        private readonly ResolveExpectedDaySeconds $resolveExpectedDaySeconds,
        private readonly NotifyPtoApprovers $notifyApprovers,
        private readonly CheckPtoBalance $checkPtoBalance,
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

        return PtoMemberLock::run($organization->id, $member->id, function () use ($organization, $member, $dates, $hours, $context): Collection {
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

            $errors    = $this->errorsFor($organization, $member, $dates, $days, $expected);
            $partOfDay = false;

            if ($hours !== null && $errors === []) {
                $seconds = (int) round($hours * 3600);

                if ($seconds > $expected[0]) {
                    $errors['hours'] = __('You can take at most :hours hours off on :day.', [
                        'hours' => round($expected[0] / 3600, 2),
                        'day'   => $this->formatDay($days[0], DateFormat::DAY_LABEL),
                    ]);
                } else {
                    $partOfDay   = $seconds < $expected[0];
                    $expected[0] = $seconds;
                }
            }

            if ($errors === []) {
                $errors = $this->balanceErrors($organization, $member, array_combine($dates, $expected), $hours !== null);
            }

            if ($errors !== []) {
                Log::info('PTO request refused', [...$context, 'errors' => $errors]);

                throw ValidationException::withMessages($errors);
            }

            $batchId = (string) Str::uuid();

            $requests = DB::transaction(function () use ($member, $dates, $expected, $batchId, $partOfDay): Collection {
                $created = collect($dates)->map(fn(string $date, int $index): PtoRequest => PtoRequest::query()->create([
                    'user_id'          => $member->id,
                    'batch_id'         => $batchId,
                    'date'             => $date,
                    'expected_seconds' => $expected[$index],
                    'part_of_day'      => $partOfDay,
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
    private function errorsFor(Organization $organization, User $member, array $dates, array $days, array $expected): array
    {
        $timezone  = $organization->resolvedTimezone();
        $today     = CarbonImmutable::now($timezone)->startOfDay();
        $horizon   = $today->addYear();
        $requested = $this->liveRequestDates($member, $dates);
        $ptoDays   = $this->ptoDates($member, $dates, $timezone);
        $errors    = [];

        $alreadyRequested = [];

        foreach ($days as $index => $day) {
            $label = $this->formatDay($day, DateFormat::DAY_LABEL);

            $message = match (true) {
                $day->toDateString() < $today->toDateString()   => __(':day is in the past.', ['day' => $label]),
                $day->toDateString() > $horizon->toDateString() => __(':day is more than a year away.', ['day' => $label]),
                in_array($dates[$index], $requested, true)      => null,
                in_array($dates[$index], $ptoDays, true)        => __(':day is already recorded as time off.', ['day' => $label]),
                default                                         => null,
            };

            if (!is_null($message)) {
                $errors["dates.$index"] = $message;
            } elseif (in_array($dates[$index], $requested, true)) {
                $alreadyRequested[] = $index;
            }
        }

        if ($alreadyRequested !== []) {
            $errors['dates.' . $alreadyRequested[0]] = __('You already requested :days off.', [
                'days' => $this->describeDays($days, $alreadyRequested),
            ]);
        }

        return $errors;
    }

    /**
     * @param array<string, int> $secondsByDate
     *
     * @return array<string, string>
     */
    private function balanceErrors(Organization $organization, User $member, array $secondsByDate, bool $partOfDay): array
    {
        $shortfall = $this->checkPtoBalance->handle($organization, $member, $secondsByDate);

        if ($shortfall === null) {
            return [];
        }

        if ($shortfall['available'] === 0) {
            return ['dates' => __("You've used all your time off for :year. It resets on 1 Jan.", ['year' => $shortfall['year']])];
        }

        $message = __('You have :available available and this asks for :requested.', [
            'available' => PtoHours::format($shortfall['available']),
            'requested' => PtoHours::format($shortfall['requested']),
        ]);

        return $partOfDay
            ? ['hours' => $message . ' ' . __('Pick fewer hours.')]
            : ['dates' => $message . ' ' . __('Pick fewer days, or switch to Part of day.')];
    }

    /**
     * Joins the given days into one phrase, collapsing runs of neighbouring requested days
     * (weekends are not in the list, so Friday and Monday are neighbours) into ranges.
     *
     * @param list<CarbonImmutable> $days
     * @param non-empty-list<int> $indexes positions in $days, ascending
     */
    private function describeDays(array $days, array $indexes): string
    {
        $runs = [];

        foreach ($indexes as $index) {
            $last = array_key_last($runs);

            if (!is_null($last) && $runs[$last][1] === $index - 1) {
                $runs[$last][1] = $index;
            } else {
                $runs[] = [$index, $index];
            }
        }

        $phrases = collect($runs)->map(function (array $run) use ($days): string {
            [$first, $last] = $run;

            if ($first === $last) {
                return $this->formatDay($days[$first], DateFormat::DAY_LABEL);
            }

            return $this->formatDay($days[$first], 'MMM D, YYYY') . ' – ' . $this->formatDay($days[$last], 'MMM D, YYYY');
        });

        if ($phrases->count() === 1) {
            return (string) $phrases->first();
        }

        return $phrases->slice(0, -1)->implode(', ') . ' ' . __('and') . ' ' . $phrases->last();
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
     * Local days (organization timezone) that already hold a PTO time entry.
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

    /** A day in the language of the person making the request. */
    private function formatDay(CarbonImmutable $day, string $format): string
    {
        return $day->isoFormat($format);
    }
}
