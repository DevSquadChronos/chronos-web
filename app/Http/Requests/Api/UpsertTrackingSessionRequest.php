<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\DTO\Tracking\TrackingPeriodDTO;
use App\DTO\Tracking\TrackingSessionSyncDTO;
use App\Enums\TrackingSessionStatus;
use App\Models\Organization;
use App\Models\Task;
use App\Rules\Iso8601Instant;
use App\Support\Tracking\TrackedDuration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpsertTrackingSessionRequest extends FormRequest
{
    private const int MAX_DURATION_SECONDS = 86400;

    private const int CLOCK_SKEW_TOLERANCE_SECONDS = 5;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'client_session_id'    => ['required', 'uuid:4'],
            'task_id'              => ['required', 'integer'],
            'started_at'           => ['required', $instant],
            'status'               => ['required', Rule::enum(TrackingSessionStatus::class)],
            'periods'              => ['required', 'array', 'min:1'],
            'periods.*.started_at' => ['required', $instant],
            'periods.*.ended_at'   => ['nullable', $instant],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateTaskIsInCallerProjects($validator);
            $this->validatePeriods($validator, $this->toDTO());
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function toDTO(): TrackingSessionSyncDTO
    {
        /** @var array{client_session_id: string, task_id: int|string, started_at: string, status: string, periods: array<int, array{started_at: string, ended_at?: ?string}>} $payload */
        $payload = $this->only(['client_session_id', 'task_id', 'started_at', 'status', 'periods']);

        return TrackingSessionSyncDTO::fromArray($payload);
    }

    /** @return array<string, mixed> */
    public function submittedPayload(): array
    {
        return $this->only(['client_session_id', 'task_id', 'started_at', 'status', 'periods']);
    }

    private function validateTaskIsInCallerProjects(Validator $validator): void
    {
        $isReachable = Task::query()
            ->whereKey($this->integer('task_id'))
            ->inProjectsForMember($this->user()->id)
            ->excludingEpics()
            ->exists();

        if (!$isReachable) {
            $validator->errors()->add('task_id', __('The selected task is not available in this organization.'));
        }
    }

    private function validatePeriods(Validator $validator, TrackingSessionSyncDTO $sync): void
    {
        $lastIndex         = count($sync->periods) - 1;
        $sessionStart      = $sync->startedAt;
        $sessionEnd        = CarbonImmutable::now()->addSeconds(self::CLOCK_SKEW_TOLERANCE_SECONDS);
        $previousEnd       = null;
        $totalMilliseconds = 0;

        foreach ($sync->periods as $index => $period) {
            $error = $this->periodError($period, $index === $lastIndex, $previousEnd, $sessionStart, $sessionEnd);

            if ($error !== null) {
                $validator->errors()->add("periods.{$index}.{$error['field']}", $error['message']);

                continue;
            }

            $previousEnd = $period->endedAt;
            $totalMilliseconds += TrackedDuration::millisecondsBetween($period->startedAt, $period->endedAt);
        }

        $this->validateOpenPeriodMatchesStatus($validator, $sync);

        if (TrackedDuration::secondsFromMilliseconds($totalMilliseconds) > self::MAX_DURATION_SECONDS) {
            $validator->errors()->add('periods', __('A tracking session cannot exceed 24 hours.'));
        }
    }

    /** @return array{field: string, message: string}|null */
    private function periodError(
        TrackingPeriodDTO $period,
        bool $isLastPeriod,
        ?CarbonImmutable $previousEnd,
        CarbonImmutable $sessionStart,
        CarbonImmutable $sessionEnd,
    ): ?array {
        if ($period->endedAt instanceof CarbonImmutable && $period->endedAt->lessThan($period->startedAt)) {
            return ['field' => 'ended_at', 'message' => __('A period cannot end before it started.')];
        }

        if ($period->isOpen() && !$isLastPeriod) {
            return ['field' => 'ended_at', 'message' => __('Only the last period may still be open.')];
        }

        if ($previousEnd instanceof CarbonImmutable && $period->startedAt->lessThan($previousEnd)) {
            return ['field' => 'started_at', 'message' => __('Periods must be ordered chronologically and must not overlap.')];
        }

        if ($period->startedAt->lessThan($sessionStart) || $period->startedAt->greaterThan($sessionEnd)) {
            return ['field' => 'started_at', 'message' => __('A period must fall within the session window.')];
        }

        if ($period->endedAt instanceof CarbonImmutable && $period->endedAt->greaterThan($sessionEnd)) {
            return ['field' => 'ended_at', 'message' => __('A period must fall within the session window.')];
        }

        return null;
    }

    private function validateOpenPeriodMatchesStatus(Validator $validator, TrackingSessionSyncDTO $sync): void
    {
        $hasOpenPeriod = $sync->lastPeriod()->isOpen();

        if ($hasOpenPeriod && !$sync->status->isRunning()) {
            $validator->errors()->add('periods', __('Only a running session may have an open period.'));
        }

        if (!$hasOpenPeriod && $sync->status->isRunning()) {
            $validator->errors()->add('periods', __('A running session must have an open period.'));
        }
    }
}
