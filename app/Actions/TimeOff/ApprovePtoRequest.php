<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Enums\PtoRequestStatus;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Notifications\PtoRequestApproved;
use App\Support\PtoDayLock;
use App\Support\PtoHours;
use App\Support\PtoMemberLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Approves a Pending or Declined request, every day of its period at once, and records each
 * day off as its own PTO entry of the requested hours, starting at midnight (00:00) of that
 * local day in the organization's timezone, so a period never becomes one entry spanning days.
 *
 * Unlike the integration API, approval never overwrites tracked time: it
 * coexists with the PTO entry. It is refused when that local day already holds
 * a PTO entry. It runs under the same per-day lock as the integration API, held until the
 * transaction commits, so the two flows cannot both pass the check for one day.
 */
class ApprovePtoRequest
{
    private const string START_TIME = '00:00';

    public function __construct(
        private readonly CreateTimeEntry $createTimeEntry,
        private readonly CheckPtoBalance $checkPtoBalance,
    ) {}

    /** @throws ValidationException */
    public function handle(PtoRequest $ptoRequest, User $approver): PtoRequest
    {
        $localDates = array_values(PtoRequest::query()->periodOf($ptoRequest)->get()
            ->map(fn(PtoRequest $day): string => $day->date->toDateString())
            ->all());

        return PtoDayLock::run($ptoRequest->organization_id, $ptoRequest->user_id, $localDates, fn(): PtoRequest => PtoMemberLock::run($ptoRequest->organization_id, $ptoRequest->user_id, fn(): PtoRequest => $this->approvePeriod($ptoRequest, $approver)));
    }

    /** @throws ValidationException */
    private function approvePeriod(PtoRequest $ptoRequest, User $approver): PtoRequest
    {
        return DB::transaction(function () use ($ptoRequest, $approver): PtoRequest {
            $days = PtoRequest::query()->with('user')->lockForUpdate()->periodOf($ptoRequest)->get();

            if ($days->isEmpty()) {
                throw new ModelNotFoundException()->setModel(PtoRequest::class, [$ptoRequest->id]);
            }

            foreach ($days as $day) {
                if (!$day->isPending() && !$day->isDeclined()) {
                    throw ValidationException::withMessages(['request' => __('This request has already been decided.')]);
                }
            }

            $requester = $days->first()->user;

            /** @var Organization $organization */
            $organization = tenant();
            $timezone     = $organization->resolvedTimezone();

            $this->ensureDeclinedDaysFitBalance($organization, $requester, $days);

            foreach ($days as $day) {
                $this->approveDay($day, $requester, $approver, $timezone);
            }

            $first = $days->first();
            $last  = $days->last();

            $requester->notify(new PtoRequestApproved($first->date, $last->date));

            Log::info('PTO request approved', [
                'organization_id' => $first->organization_id,
                'user_id'         => $first->user_id,
                'decided_by'      => $approver->id,
                'pto_request_ids' => $days->pluck('id')->all(),
            ]);

            return $first;
        });
    }

    /**
     * A declined day gave its hours back, so approving it again takes them from the balance
     * once more. Pending days are already counted.
     *
     * @param Collection<int, PtoRequest> $days
     *
     * @throws ValidationException
     */
    private function ensureDeclinedDaysFitBalance(Organization $organization, User $requester, Collection $days): void
    {
        $secondsByDate = $days->filter(fn(PtoRequest $day): bool => $day->isDeclined())
            ->mapWithKeys(fn(PtoRequest $day): array => [$day->date->toDateString() => $day->expected_seconds])
            ->all();

        $shortfall = $secondsByDate === [] ? null : $this->checkPtoBalance->handle($organization, $requester, $secondsByDate);

        if ($shortfall === null) {
            return;
        }

        $message = $shortfall['available'] === 0
            ? __(':name has used all their time off for :year.', ['name' => $requester->name, 'year' => $shortfall['year']])
            : __(':name has :available available for :year, and this request asks for :requested.', [
                'name'      => $requester->name,
                'available' => PtoHours::format($shortfall['available']),
                'year'      => $shortfall['year'],
                'requested' => PtoHours::format($shortfall['requested']),
            ]);

        Log::info('PTO approval refused', [
            'organization_id' => $organization->id,
            'user_id'         => $requester->id,
            'year'            => $shortfall['year'],
            'available'       => $shortfall['available'],
            'requested'       => $shortfall['requested'],
        ]);

        throw ValidationException::withMessages(['request' => $message]);
    }

    /** @throws ValidationException */
    private function approveDay(PtoRequest $day, User $requester, User $approver, string $timezone): void
    {
        $date     = $day->date->toDateString();
        $localDay = CarbonImmutable::parse($date, $timezone)->startOfDay();

        if ($this->hasOtherOpenRequest($day)) {
            throw ValidationException::withMessages([
                'request' => __(':day already has another open request.', ['day' => $localDay->isoFormat('ddd, MMM D, YYYY')]),
            ]);
        }

        if ($this->hasPtoOn($requester, $localDay)) {
            throw ValidationException::withMessages([
                'request' => __(':day is already recorded as time off.', ['day' => $localDay->isoFormat('ddd, MMM D, YYYY')]),
            ]);
        }

        $start = CarbonImmutable::parse("{$date} " . self::START_TIME, $timezone)->utc();

        $entry = $this->createTimeEntry->handle($requester, $approver, [
            'started_at'     => $start,
            'ended_at'       => $start->addSeconds($day->expected_seconds),
            'project_id'     => null,
            'task_id'        => null,
            'new_task_title' => null,
            'reason'         => __('Time off approved'),
            'source'         => TimeEntrySource::Pto,
        ]);

        $day->update([
            'status'        => PtoRequestStatus::Approved,
            'decided_by'    => $approver->id,
            'decided_at'    => now(),
            'time_entry_id' => $entry->id,
        ]);
    }

    private function hasOtherOpenRequest(PtoRequest $ptoRequest): bool
    {
        return PtoRequest::query()
            ->where('user_id', $ptoRequest->user_id)
            ->where('date', $ptoRequest->date->toDateString())
            ->whereKeyNot($ptoRequest->id)
            ->live()
            ->exists();
    }

    private function hasPtoOn(User $requester, CarbonImmutable $localDay): bool
    {
        $format = new TimeEntry()->getDateFormat();

        return TimeEntry::query()
            ->where('user_id', $requester->id)
            ->where('source', TimeEntrySource::Pto)
            ->where('started_at', '>=', $localDay->utc()->format($format))
            ->where('started_at', '<', $localDay->addDay()->utc()->format($format))
            ->exists();
    }
}
