<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Http\Requests\TimeEntries\Concerns\ValidatesEntryWindow;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTimeEntryRequest extends FormRequest
{
    use ResolvesTimeSubject;
    use ValidatesEntryWindow;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->entryRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateRange($validator);
            $this->validateProjectAndTask($validator);
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /**
     * The desktop API only ever acts on the caller's own time.
     */
    protected function requestedMemberId(): ?int
    {
        return null;
    }
}
