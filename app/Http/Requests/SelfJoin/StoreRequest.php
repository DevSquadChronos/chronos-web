<?php

declare(strict_types = 1);

namespace App\Http\Requests\SelfJoin;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'integer'],
        ];
    }
}
