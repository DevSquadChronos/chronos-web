<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries\Concerns;

use App\Actions\TimeEntries\ValidateEntryWindow;
use App\Models\TimeEntry;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

trait ValidatesEntryWindow
{
    /** @return array<string, array<int, mixed>> */
    protected function entryRules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'date'           => ['required', 'date_format:Y-m-d'],
            'started_at'     => ['required', $instant],
            'ended_at'       => ['required', $instant],
            'project_id'     => ['required', 'integer', 'min:1'],
            'task_id'        => ['required_without:new_task_title', 'nullable', 'integer', 'min:1'],
            'new_task_title' => ['nullable', 'string', 'max:255', 'prohibits:task_id'],
            'reason'         => ['required', 'string', 'max:500'],
            'overwrite'      => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'started_at'     => __('start time'),
            'ended_at'       => __('end time'),
            'project_id'     => __('project'),
            'task_id'        => __('task'),
            'new_task_title' => __('one-off task name'),
            'reason'         => __('reason'),
        ];
    }

    /**
     * Whether the member confirmed the entry may overwrite the time it overlaps.
     */
    public function overwrites(): bool
    {
        return $this->boolean('overwrite');
    }

    public function startedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('started_at')->toString())->utc();
    }

    public function endedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('ended_at')->toString())->utc();
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} */
    public function window(): array
    {
        $from = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $this->string('date')->toString() . ' 00:00:00',
            $this->subjectMember()->resolvedTimezone(),
        );

        return [
            'from' => $from->utc(),
            'to'   => $from->addDay()->utc(),
        ];
    }

    /**
     * Adds the failures of the rules every added or edited entry follows.
     */
    protected function validateEntry(Validator $validator, ?TimeEntry $editing = null): void
    {
        $errors = app(ValidateEntryWindow::class)->handle($this->subject(), [
            'started_at' => $this->startedAt(),
            'ended_at'   => $this->endedAt(),
            'day'        => $this->window(),
            'project_id' => $this->integer('project_id'),
            'task_id'    => $this->integer('task_id'),
            'overwrite'  => $this->overwrites(),
        ], $editing);

        foreach ($errors as $field => $message) {
            $validator->errors()->add($field, $message);
        }
    }
}
