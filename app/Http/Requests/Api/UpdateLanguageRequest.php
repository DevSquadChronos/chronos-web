<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\Language;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateLanguageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'language' => ['required', Rule::enum(Language::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'language.' . Enum::class => __('The selected language is invalid.'),
        ];
    }

    public function language(): Language
    {
        return Language::from($this->validated('language'));
    }
}
