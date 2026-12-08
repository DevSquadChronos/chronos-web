<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertStatusFilter;
use App\Models\Alert;

class UpdateRequest extends StoreRequest
{
    #[\Override]
    public function authorize(): bool
    {
        /** @var Alert $alert */
        $alert = $this->route('alert');

        return $this->user()->can('update', $alert);
    }

    /**
     * The alerts list filters and page sent along in the query string, without their defaults, so saving returns to the same list.
     *
     * @return array<string, string>
     */
    public function listFilters(): array
    {
        $filters = IndexRequest::normalizeFilters($this->query('status'), $this->query('type'), $this->query('search'));
        $page    = (int) $this->query('page');

        return array_filter([
            'status' => $filters['status'] === AlertStatusFilter::All ? null : $filters['status']->value,
            'type'   => $filters['type']?->value,
            'search' => $filters['search'],
            'page'   => $page > 1 ? (string) $page : null,
        ]);
    }
}
