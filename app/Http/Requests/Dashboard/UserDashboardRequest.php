<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Http\Requests\Dashboard\Concerns\ResolvesDashboardWindow;
use Illuminate\Foundation\Http\FormRequest;

class UserDashboardRequest extends FormRequest
{
    use ResolvesDashboardWindow;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->dashboardWindowRules();
    }
}
