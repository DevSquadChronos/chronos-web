<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Activity;

use App\Http\Requests\Api\External\Concerns\ValidatesTimeWindow;
use App\Models\User;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AddPtoRequest extends FormRequest
{
    use ValidatesTimeWindow;

    private const int MAX_PTO_HOURS = 24;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', $this->memberRule()],
            'start'   => ['required', new Iso8601Instant()],
            'end'     => ['required', new Iso8601Instant()],
            'reason'  => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['start', 'end'])) {
                    return;
                }

                if ($this->end()->lessThanOrEqualTo($this->start())) {
                    $validator->errors()->add('end', __('The PTO must end after it starts.'));

                    return;
                }

                if ($this->start()->addHours(self::MAX_PTO_HOURS)->lessThan($this->end())) {
                    $validator->errors()->add('end', __('A PTO cannot last more than :hours hours.', ['hours' => self::MAX_PTO_HOURS]));
                }
            },
        ];
    }

    public function member(): User
    {
        return User::query()->findOrFail($this->integer('user_id'));
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('start')->toString())->utc();
    }

    public function end(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('end')->toString())->utc();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
