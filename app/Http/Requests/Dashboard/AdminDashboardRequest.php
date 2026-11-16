<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Http\Requests\Dashboard\Concerns\RedirectsToPermittedDashboard;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class AdminDashboardRequest extends FormRequest
{
    use RedirectsToPermittedDashboard;

    private const array VALID_RANGES = [7, 14, 30];

    public const string VIEW_COOKIE = 'dashboard_view';

    private const array VIEW_KEYS = ['range', 'project', 'role', 'person'];

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewAdminDashboard', $organization);
    }

    protected function prepareForValidation(): void
    {
        if (array_intersect(self::VIEW_KEYS, $this->query->keys()) === []) {
            $this->merge($this->savedView());
        }

        $this->merge([
            'project' => $this->normalizeToArray($this->input('project')),
            'role'    => $this->normalizeToArray($this->input('role')),
        ]);
    }

    /**
     * The saved view goes through the same rules as the query string, so it can never widen what the user may see.
     *
     * @return array<string, mixed>
     */
    private function savedView(): array
    {
        $cookie = $this->cookie(self::VIEW_COOKIE);
        $saved  = is_string($cookie) ? json_decode($cookie, true) : null;

        return is_array($saved) && !array_is_list($saved)
            ? array_intersect_key($saved, array_flip(self::VIEW_KEYS))
            : [];
    }

    /** @return array<int, mixed> */
    private function normalizeToArray(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'range'     => ['nullable'],
            'project'   => ['array'],
            'project.*' => ['integer', 'min:1'],
            'role'      => ['array'],
            'role.*'    => ['string'],
            'person'    => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function range(): int
    {
        $range = $this->validated('range');

        if (!is_numeric($range)) {
            return self::VALID_RANGES[0];
        }

        $range = (int) $range;

        return in_array($range, self::VALID_RANGES, true) ? $range : self::VALID_RANGES[0];
    }

    /** @return array<int, int> */
    public function projectIds(): array
    {
        /** @var array<int, int|string> $projects */
        $projects = $this->validated('project');

        return array_map(fn($project) => (int) $project, $projects);
    }

    /** @return array<int, string> */
    public function roleSlugs(): array
    {
        /** @var array<int, string> */
        return $this->validated('role');
    }

    public function personId(): ?int
    {
        $person = $this->validated('person');

        return $person !== null ? (int) $person : null;
    }
}
