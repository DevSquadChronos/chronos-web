<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Illuminate\Foundation\Http\FormRequest;

class ListTasksRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'page'           => ['nullable', 'integer', 'min:1'],
            'limit'          => ['nullable', 'integer', 'min:1', 'max:200'],
            'project_id'     => ['nullable', 'integer', $organization->exists('projects', 'id')],
            'modified_since' => ['nullable', new Iso8601Instant()],
        ];
    }
}
