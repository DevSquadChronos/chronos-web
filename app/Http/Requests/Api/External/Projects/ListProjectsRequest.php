<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Projects;

use Illuminate\Foundation\Http\FormRequest;

class ListProjectsRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'page'             => ['nullable', 'integer', 'min:1'],
            'limit'            => ['nullable', 'integer', 'min:1', 'max:200'],
            'search'           => ['nullable', 'string', 'max:255'],
            'include_archived' => ['nullable', 'in:true,false,1,0'],
        ];
    }
}
