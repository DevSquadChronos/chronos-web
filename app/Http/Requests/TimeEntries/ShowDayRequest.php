<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ShowDayRequest extends FormRequest
{
    use ResolvesTimeSubject;

    public const string SESSION_KEY = 'time_edit_date';

    public const string SESSION_MEMBER_KEY = 'time_edit_member';

    private ?string $resolvedDate = null;

    private ?TimeEntry $linkedEntry = null;

    private bool $linkedEntryResolved = false;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'entry'  => ['nullable', 'integer', 'min:1'],
            'member' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function timezone(): string
    {
        return $this->subjectMember()->resolvedTimezone();
    }

    public function viewedDate(): string
    {
        return $this->resolvedDate ??= $this->resolveDate();
    }

    public function highlightedEntryId(): ?int
    {
        $entry = $this->integer('entry');

        return $entry > 0 ? $entry : null;
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} */
    public function window(): array
    {
        $from = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $this->viewedDate() . ' 00:00:00', $this->timezone());

        return [
            'from' => $from->utc(),
            'to'   => $from->addDay()->utc(),
        ];
    }

    protected function rememberedMemberId(): ?int
    {
        $stored = $this->session()->get(self::SESSION_MEMBER_KEY);

        return is_int($stored) && $stored > 0 ? $stored : null;
    }

    private function resolveDate(): string
    {
        $today = CarbonImmutable::now($this->timezone())->toDateString();

        $linked = $this->dayOfLinkedEntry();

        if ($linked !== null) {
            return $linked;
        }

        $stored = $this->session()->get(self::SESSION_KEY);

        return is_string($stored)
            && CarbonImmutable::canBeCreatedFromFormat($stored, 'Y-m-d')
            && $stored <= $today
                ? $stored
                : $today;
    }

    public function linkedEntry(): ?TimeEntry
    {
        if ($this->linkedEntryResolved) {
            return $this->linkedEntry;
        }

        $this->linkedEntryResolved = true;

        $id = $this->highlightedEntryId();

        if ($id === null) {
            return null;
        }

        return $this->linkedEntry = TimeEntry::query()
            ->where('id', $id)
            ->where('user_id', $this->subjectMember()->id)
            ->first();
    }

    private function dayOfLinkedEntry(): ?string
    {
        return $this->linkedEntry()?->started_at?->setTimezone($this->timezone())->toDateString();
    }
}
