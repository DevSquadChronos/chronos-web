<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDeviceRequest extends FormRequest
{
    use ResolvesRouteOrganization;

    public function authorize(): bool
    {
        return $this->user()->can('store', [Device::class, $this->organization()]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'identifier'    => ['required', 'string', 'uuid'],
            'computer_name' => ['nullable', 'string', 'max:255'],
            'app_version'   => ['nullable', 'string', 'max:50'],
        ];
    }

    /** @return array{identifier: string, computer_name: ?string, app_version: ?string} */
    public function deviceAttributes(): array
    {
        return [
            'identifier'    => $this->string('identifier')->toString(),
            'computer_name' => $this->validated('computer_name'),
            'app_version'   => $this->validated('app_version'),
        ];
    }
}
