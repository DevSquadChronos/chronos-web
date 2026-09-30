<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Http\Requests\TimeEntries\Concerns\ValidatesEntryWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreRequest extends FormRequest
{
    use ResolvesTimeSubject;
    use ValidatesEntryWindow;

    public function authorize(): bool
    {
        $this->abortUnlessSubjectIsWritable();

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->entryRules(),
            'member' => ['nullable', 'integer', 'min:1'],
        ];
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
}
