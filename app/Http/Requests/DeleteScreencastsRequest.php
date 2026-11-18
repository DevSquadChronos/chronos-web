<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class DeleteScreencastsRequest extends FormRequest
{
    use ResolvesTimeSubject;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'member' => ['nullable', 'integer', 'min:1'],
            'ids'    => ['required', 'array', 'min:1', 'max:500'],
            'ids.*'  => ['integer', $organization->exists('screenshots', 'id')],
        ];
    }
}
