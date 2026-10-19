<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Enums\DashboardScope;
use App\Http\Requests\Dashboard\Concerns\ResolvesDashboardWindow;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class TeamDashboardRequest extends FormRequest
{
    use ResolvesDashboardWindow;

    public function authorize(ResolveDashboardVisibility $visibility): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $this->user();

        return $visibility->scopeFor($organization, $user) !== DashboardScope::Self;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'project' => $this->normalizeToArray($this->input('project')),
            'role'    => $this->normalizeToArray($this->input('role')),
            'people'  => $this->normalizeToArray($this->input('people')),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->dashboardWindowRules(),
            'project'   => ['array'],
            'project.*' => ['integer', 'min:1'],
            'role'      => ['array'],
            'role.*'    => ['string'],
            'people'    => ['array'],
            'people.*'  => ['integer', 'min:1'],
        ];
    }

    /** @return array<int, int> */
    public function projectIds(): array
    {
        return $this->integerList('project');
    }

    /** @return array<int, string> */
    public function roleSlugs(): array
    {
        /** @var array<int, string> */
        return $this->validated('role');
    }

    /** @return array<int, int> */
    public function peopleIds(): array
    {
        return $this->integerList('people');
    }

    /** @return array<int, mixed> */
    private function normalizeToArray(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }

    /** @return array<int, int> */
    private function integerList(string $key): array
    {
        /** @var array<int, int|string> $values */
        $values = $this->validated($key);

        return array_values(array_map(fn(int | string $value) => (int) $value, $values));
    }
}
