<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ResolvesRouteProject;
use Illuminate\Foundation\Http\FormRequest;

class SyncProjectJiraRequest extends FormRequest
{
    use ResolvesRouteProject;

    public function authorize(): bool
    {
        return $this->user()->can('syncJira', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }
}
