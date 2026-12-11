<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use Illuminate\Foundation\Http\FormRequest;

class ListProjectsRequest extends FormRequest
{
    use ResolvesRouteOrganization;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }
}
