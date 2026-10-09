<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Http\Requests\Dashboard\Concerns\RedirectsToPermittedDashboard;
use App\Http\Requests\Dashboard\Concerns\ResolvesDashboardWindow;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class UserDashboardRequest extends FormRequest
{
    use RedirectsToPermittedDashboard;
    use ResolvesDashboardWindow;

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewUserDashboard', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->dashboardWindowRules();
    }
}
