<?php

declare(strict_types = 1);

namespace App\Http\Requests\Reports;

use App\Enums\HoursByProjectGroup;
use Illuminate\Validation\Rule;

class HoursByProjectExportRequest extends ReportsRequest
{
    /** @return array<string, array<int, mixed>> */
    #[\Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'group' => ['nullable', Rule::enum(HoursByProjectGroup::class)],
        ];
    }

    public function group(): HoursByProjectGroup
    {
        return $this->enum('group', HoursByProjectGroup::class) ?? HoursByProjectGroup::default();
    }
}
