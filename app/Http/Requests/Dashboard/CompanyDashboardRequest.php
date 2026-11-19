<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Enums\DashboardPeriod;
use App\Http\Requests\Dashboard\Concerns\RedirectsToPermittedDashboard;
use App\Http\Requests\Dashboard\Concerns\ResolvesDashboardWindow;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class CompanyDashboardRequest extends FormRequest
{
    use RedirectsToPermittedDashboard;
    use ResolvesDashboardWindow;

    /** @var array<int, DashboardPeriod> */
    public const array PERIODS = [
        DashboardPeriod::Today,
        DashboardPeriod::ThisWeek,
        DashboardPeriod::ThisMonth,
        DashboardPeriod::Past30Days,
        DashboardPeriod::Range,
    ];

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewCompanyInsights', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            ...$this->dashboardWindowRules(),
            'role' => ['nullable', 'string', $organization->exists('roles', 'slug')],
        ];
    }

    public function period(): DashboardPeriod
    {
        $period = DashboardPeriod::tryFrom($this->string('period')->toString());

        return in_array($period, self::PERIODS, true) ? $period : DashboardPeriod::ThisMonth;
    }

    public function roleSlug(): ?string
    {
        $role = $this->validated('role');

        return is_string($role) && $role !== '' ? $role : null;
    }
}
