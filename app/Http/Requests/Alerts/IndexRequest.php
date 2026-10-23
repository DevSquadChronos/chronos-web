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
        $status = $this->validated('status');
        $type   = $this->validated('type');
        $search = $this->string('search')->trim()->value();

        return [
            'status' => in_array($status, ['active', 'paused'], true) ? $status : 'all',
            'type'   => is_string($type) ? AlertType::tryFrom($type) : null,
            'search' => $search === '' ? null : $search,
        ];
    }
}
