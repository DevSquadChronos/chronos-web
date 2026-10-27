<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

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
     * @return array{status: 'all'|'active'|'paused', type: ?AlertType, search: ?string}
     */
    public function filters(): array
    {
        return self::normalizeFilters($this->validated('status'), $this->validated('type'), $this->string('search')->value());
    }

    /** @return array{status: 'all'|'active'|'paused', type: ?AlertType, search: ?string} */
    public static function normalizeFilters(mixed $status, mixed $type, mixed $search): array
    {
        $search = is_string($search) ? trim($search) : '';

        return [
            'status' => in_array($status, ['active', 'paused'], true) ? $status : 'all',
            'type'   => is_string($type) ? AlertType::tryFrom($type) : null,
            'search' => $search === '' ? null : $search,
        ];
    }
}
