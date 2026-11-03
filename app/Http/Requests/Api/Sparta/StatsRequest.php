<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\Sparta;

use App\Http\Requests\Api\Sparta\Concerns\ValidatesSpartaWindow;
use Illuminate\Foundation\Http\FormRequest;

class StatsRequest extends FormRequest
{
    use ValidatesSpartaWindow;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->windowRules(),
            'user_id' => ['required', 'integer', $this->memberRule()],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return $this->windowChecks();
    }

    public function memberId(): int
    {
        return $this->integer('user_id');
    }
}
