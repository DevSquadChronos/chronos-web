<?php

declare(strict_types = 1);

namespace App\Http\Requests\Members;

use App\Enums\MemberDetailTab;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'tab'         => ['nullable', Rule::enum(MemberDetailTab::class)],
            'usbPage'     => ['nullable', 'integer', 'min:1'],
            'filesEvent'  => ['nullable', 'integer'],
            'filesSearch' => ['nullable', 'string', 'max:255'],
            'filesPage'   => ['nullable', 'integer', 'min:1'],
            'gitPage'     => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function tab(): MemberDetailTab
    {
        /** @var string|null $tab */
        $tab = $this->validated('tab');

        return MemberDetailTab::tryFrom((string) $tab) ?? MemberDetailTab::RolesPermissions;
    }

    public function filesEvent(): ?int
    {
        $filesEvent = $this->validated('filesEvent');

        return is_null($filesEvent) ? null : (int) $filesEvent;
    }

    public function filesSearch(): ?string
    {
        /** @var string|null */
        return $this->validated('filesSearch');
    }
}
