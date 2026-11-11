<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External;

use App\Http\Requests\Api\External\Concerns\ValidatesTimeWindow;
use Illuminate\Foundation\Http\FormRequest;

class StatsRequest extends FormRequest
{
    use ValidatesTimeWindow;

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
