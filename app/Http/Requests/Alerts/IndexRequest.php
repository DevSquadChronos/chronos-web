<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertStatusFilter;
use App\Enums\AlertType;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string'],
            'type'   => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Unknown status or type values fall back to the defaults instead of failing.
     *
     * @return array{status: AlertStatusFilter, type: ?AlertType, search: ?string}
     */
    public function filters(): array
    {
        return self::normalizeFilters($this->validated('status'), $this->validated('type'), $this->string('search')->value());
    }

    /** @return array{status: AlertStatusFilter, type: ?AlertType, search: ?string} */
    public static function normalizeFilters(mixed $status, mixed $type, mixed $search): array
    {
        $search = is_string($search) ? trim($search) : '';

        return [
            'status' => (is_string($status) ? AlertStatusFilter::tryFrom($status) : null) ?? AlertStatusFilter::All,
            'type'   => is_string($type) ? AlertType::tryFrom($type) : null,
            'search' => $search === '' ? null : $search,
        ];
    }
}
