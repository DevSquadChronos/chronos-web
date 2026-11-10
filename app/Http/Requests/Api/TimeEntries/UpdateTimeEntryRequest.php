<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Http\Requests\TimeEntries\Concerns\ValidatesEntryWindow;
use App\Models\Organization;
use App\Models\TimeEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTimeEntryRequest extends FormRequest
{
    use ResolvesTimeSubject;
    use ValidatesEntryWindow;

    private ?TimeEntry $entry = null;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization())
            && $this->user()->can('update', $this->entry());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->entryRules(),
            'version' => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $entry = $this->entry();

            if ($entry->updated_at?->toIso8601ZuluString('millisecond') !== $this->string('version')->toString()) {
                $validator->errors()->add('version', __('This entry changed somewhere else. Reload the day and try again.'));

                return;
            }

            if ($entry->isRunning()) {
                $validator->errors()->add('ended_at', __('An entry that is still running cannot be edited.'));

                return;
            }

            $this->validateRange($validator, $entry);
            $this->validateProjectAndTask($validator, $entry);
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /**
     * The caller's own entry; anyone else's entry, or one from another organization, is a 404.
     */
    public function entry(): TimeEntry
    {
        return $this->entry ??= TimeEntry::query()
            ->whereKey((int) $this->route('timeEntryId'))
            ->where('user_id', $this->user()->id)
            ->firstOrFail();
    }

    /**
     * The desktop API only ever acts on the caller's own time.
     */
    protected function requestedMemberId(): ?int
    {
        return null;
    }
}
