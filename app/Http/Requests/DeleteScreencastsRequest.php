<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeleteScreencastsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:screenshots,id'],
        ];
    }

    /** @return array<int, int> */
    public function ids(): array
    {
        /** @var array<int, int> $ids */
        $ids = $this->validated('ids');

        return $ids;
    }
}
