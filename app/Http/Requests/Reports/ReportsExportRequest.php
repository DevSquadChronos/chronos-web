<?php

declare(strict_types = 1);

namespace App\Http\Requests\Reports;

use App\Enums\OverviewSortColumn;
use App\Enums\SortDirection;
use Illuminate\Validation\Rule;

class ReportsExportRequest extends ReportsRequest
{
    /** @return array<string, array<int, mixed>> */
    #[\Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'sort'      => ['nullable', Rule::enum(OverviewSortColumn::class)],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    public function sortColumn(): OverviewSortColumn
    {
        return $this->enum('sort', OverviewSortColumn::class) ?? OverviewSortColumn::Tracked;
    }

    public function sortDirection(): SortDirection
    {
        return $this->enum('direction', SortDirection::class) ?? SortDirection::Desc;
    }
}
