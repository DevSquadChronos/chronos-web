<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Models\TimeEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class DestroyRequest extends FormRequest
{
    use ResolvesTimeSubject;

    public function authorize(): bool
    {
        return $this->belongsToSubject($this->entry())
            && $this->user()->can('delete', $this->entry());
    }

    #[\Override]
    protected function failedAuthorization(): never
    {
        $entry = $this->entry();

        if ($entry->isPto() && $this->belongsToSubject($entry)) {
            Gate::forUser($this->user())->inspect('delete', $entry)->authorize();
        }

        abort(404);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reason'  => ['required', 'string', 'max:500'],
            'version' => ['required', 'string'],
            'member'  => ['nullable', 'integer', 'min:1'],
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
                $validator->errors()->add('reason', __('An entry that is still running cannot be removed.'));
            }
        });
    }

    public function entry(): TimeEntry
    {
        /** @var TimeEntry $entry */
        $entry = $this->route('timeEntry');

        return $entry;
    }
}
