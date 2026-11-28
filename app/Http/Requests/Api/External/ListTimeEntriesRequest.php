<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTimeEntriesRequest extends FormRequest
{
    private const int MAX_WINDOW_DAYS = 45;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'page'  => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'from'  => ['required', new Iso8601Instant()],
            'to'    => [
                'required',
                new Iso8601Instant(),
                'after:from',
                fn(string $attribute, mixed $value, Closure $fail) => $this->exceedsMaxWindow($value)
                    ? $fail(__('The window cannot span more than :days days.', ['days' => self::MAX_WINDOW_DAYS]))
                    : null,
            ],
            'time_basis'      => ['nullable', Rule::in(['started_at', 'updated_at'])],
            'user_id'         => ['nullable', 'integer', Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id)],
            'project_id'      => ['nullable', 'integer', $organization->exists('projects', 'id')],
            'include_deleted' => ['nullable', 'in:true,false,1,0'],
        ];
    }

    private function exceedsMaxWindow(mixed $to): bool
    {
        $from = strtotime((string) $this->input('from'));
        $to   = strtotime((string) $to);

        return $from !== false && $to !== false && $to - $from > self::MAX_WINDOW_DAYS * 86400;
    }
}
