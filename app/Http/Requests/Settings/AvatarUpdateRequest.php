<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AvatarUpdateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => __('Choose an image to upload.'),
            'avatar.image'    => __('The profile icon must be a JPG, PNG or WEBP image.'),
            'avatar.mimes'    => __('The profile icon must be a JPG, PNG or WEBP image.'),
            'avatar.max'      => __('The profile icon must be 5 MB or smaller.'),
            'avatar.uploaded' => __('The profile icon could not be uploaded. Try a smaller image.'),
        ];
    }
}
