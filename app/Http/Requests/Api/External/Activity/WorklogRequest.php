<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Activity;

use App\Http\Requests\Api\External\Concerns\ValidatesTimeWindow;
use Illuminate\Foundation\Http\FormRequest;

class WorklogRequest extends FormRequest
{
    use ValidatesTimeWindow;

    public const int DEFAULT_PER_PAGE = 500;

    public const int MAX_PER_PAGE = 1000;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->windowRules(),
            'user_id'  => ['nullable', 'integer', $this->memberRule()],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_PER_PAGE],
            'cursor'   => ['nullable', 'string'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return $this->windowChecks();
    }

    public function memberId(): ?int
    {
        return $this->filled('user_id') ? $this->integer('user_id') : null;
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
