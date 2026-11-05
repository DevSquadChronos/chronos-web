<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Concerns;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * The `[from, to)` window and member rules shared by the External API read endpoints,
 * mirroring the Time Doctor 2 worklog and stats queries.
 */
trait ValidatesTimeWindow
{
    private const int MAX_WINDOW_DAYS = 31;

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('from')->toString())->utc();
    }

    public function to(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('to')->toString())->utc();
    }

    /** @return array<string, array<int, mixed>> */
    protected function windowRules(): array
    {
        return [
            'from' => ['required', new Iso8601Instant()],
            'to'   => ['required', new Iso8601Instant()],
        ];
    }

    protected function memberRule(): Exists
    {
        /** @var Organization $organization */
        $organization = tenant();

        return Rule::exists('organization_user', 'user_id')->where('organization_id', $organization->id);
    }

    /** @return array<int, callable(Validator): void> */
    protected function windowChecks(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to'])) {
                    return;
                }

                if ($this->to()->lessThanOrEqualTo($this->from())) {
                    $validator->errors()->add('to', __('The window must end after it starts.'));

                    return;
                }

                if ($this->from()->addDays(self::MAX_WINDOW_DAYS)->lessThan($this->to())) {
                    $validator->errors()->add('to', __('The window cannot span more than :days days.', ['days' => self::MAX_WINDOW_DAYS]));
                }
            },
        ];
    }
}
