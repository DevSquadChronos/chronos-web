<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Http\Requests\Dashboard\Concerns\RedirectsToPermittedDashboard;
use App\Http\Requests\Dashboard\Concerns\ResolvesDashboardWindow;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class TeamDashboardRequest extends FormRequest
{
    use RedirectsToPermittedDashboard;
    use ResolvesDashboardWindow;

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewTeamDashboard', $organization);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'project' => Arr::wrap($this->input('project')),
            'role'    => Arr::wrap($this->input('role')),
            'people'  => Arr::wrap($this->input('people')),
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

    /** @return array<int, int> */
    private function integerList(string $key): array
    {
        /** @var array<int, int|string> $values */
        $values = $this->validated($key);

        return array_values(array_map(fn(int | string $value) => (int) $value, $values));
    }
}
