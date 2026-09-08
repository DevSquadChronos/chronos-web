<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\TrackingSessionStatus;
use App\Models\Organization;
use App\Models\Task;
use App\Support\Tracking\TrackedDuration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpsertTrackingSessionRequest extends FormRequest
{
    private const array ISO_8601_FORMATS = [
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s.vP',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:s.v\Z',
    ];

    private const int MAX_DURATION_SECONDS = 86400;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('view', $this->organization()), 404);

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $timestamp = 'date_format:' . implode(',', self::ISO_8601_FORMATS);

        return [
            'client_session_id'    => ['required', 'uuid:4'],
            'task_id'              => ['required', 'integer'],
            'started_at'           => ['required', $timestamp],
            'ended_at'             => ['nullable', $timestamp, 'required_if:status,stopped', 'prohibited_unless:status,stopped'],
            'status'               => ['required', Rule::enum(TrackingSessionStatus::class)],
            'periods'              => ['required', 'array', 'min:1'],
            'periods.*.started_at' => ['required', $timestamp],
            'periods.*.ended_at'   => ['nullable', $timestamp],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateTaskIsInCallerProjects($validator);
            $this->validatePeriods($validator);
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ended_at.required_if'       => 'A stopped session must report when it ended.',
            'ended_at.prohibited_unless' => 'Only a stopped session can report when it ended.',
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function status(): TrackingSessionStatus
    {
        return TrackingSessionStatus::from($this->string('status')->value());
    }

    public function sessionStartedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('started_at')->value());
    }

    public function sessionEndedAt(): ?CarbonImmutable
    {
        $endedAt = $this->input('ended_at');

        return $endedAt === null ? null : CarbonImmutable::parse((string) $endedAt);
    }

    /** @return array<int, array{started_at: CarbonImmutable, ended_at: ?CarbonImmutable}> */
    public function periods(): array
    {
        /** @var array<int, array{started_at: string, ended_at?: string|null}> $periods */
        $periods = $this->input('periods', []);

        return array_map(fn(array $period): array => [
            'started_at' => CarbonImmutable::parse($period['started_at']),
            'ended_at'   => isset($period['ended_at']) ? CarbonImmutable::parse($period['ended_at']) : null,
        ], $periods);
    }

    private function validateTaskIsInCallerProjects(Validator $validator): void
    {
        $isReachable = $this->organization()->run(fn(): bool => Task::query()
            ->whereKey($this->integer('task_id'))
            ->inProjectsForMember($this->user()->id)
            ->exists());

        if (!$isReachable) {
            $validator->errors()->add('task_id', 'The selected task is not available in this organization.');
        }
    }

    private function validatePeriods(Validator $validator): void
    {
        $periods           = $this->periods();
        $lastIndex         = count($periods) - 1;
        $sessionStart      = $this->sessionStartedAt();
        $sessionEnd        = $this->sessionEndedAt() ?? CarbonImmutable::now();
        $previousEnd       = null;
        $totalMilliseconds = 0;

        foreach ($periods as $index => $period) {
            $key = "periods.{$index}";

            if ($period['ended_at'] instanceof CarbonImmutable && $period['ended_at']->lessThan($period['started_at'])) {
                $validator->errors()->add("{$key}.ended_at", 'A period cannot end before it started.');

                continue;
            }

            if ($period['ended_at'] === null && $index !== $lastIndex) {
                $validator->errors()->add("{$key}.ended_at", 'Only the last period may still be open.');

                continue;
            }

            if ($previousEnd instanceof CarbonImmutable && $period['started_at']->lessThan($previousEnd)) {
                $validator->errors()->add("{$key}.started_at", 'Periods must be ordered chronologically and must not overlap.');

                continue;
            }

            if ($period['started_at']->lessThan($sessionStart) || $period['started_at']->greaterThan($sessionEnd)) {
                $validator->errors()->add("{$key}.started_at", 'A period must fall within the session window.');

                continue;
            }

            if ($period['ended_at'] instanceof CarbonImmutable && $period['ended_at']->greaterThan($sessionEnd)) {
                $validator->errors()->add("{$key}.ended_at", 'A period must fall within the session window.');

                continue;
            }

            $previousEnd = $period['ended_at'];
            $totalMilliseconds += TrackedDuration::millisecondsBetween($period['started_at'], $period['ended_at']);
        }

        $this->validateOpenPeriodMatchesStatus($validator, $periods[$lastIndex]['ended_at'] === null);

        if (TrackedDuration::secondsFromMilliseconds($totalMilliseconds) > self::MAX_DURATION_SECONDS) {
            $validator->errors()->add('periods', 'A tracking session cannot exceed 24 hours.');
        }
    }

    private function validateOpenPeriodMatchesStatus(Validator $validator, bool $hasOpenPeriod): void
    {
        if ($hasOpenPeriod && !$this->status()->isRunning()) {
            $validator->errors()->add('periods', 'Only a running session may have an open period.');
        }

        if (!$hasOpenPeriod && $this->status()->isRunning()) {
            $validator->errors()->add('periods', 'A running session must have an open period.');
        }
    }
}
