<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\AuthorizesTrackingSession;
use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\TrackingSession;
use App\Support\DateFormat;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTimeReportRequest extends FormRequest
{
    use AuthorizesTrackingSession;
    use ResolvesRouteOrganization;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'elapsed_ms'  => ['required', 'integer', 'min:1', 'max:90000'],
            'captured_at' => ['required', 'date_format:' . DateFormat::ISO_8601_OFFSET],
        ];
    }

    public function elapsedMilliseconds(): int
    {
        return $this->integer('elapsed_ms');
    }

    protected function canUseTrackingSession(TrackingSession $trackingSession): bool
    {
        return $this->user()->can('reportTime', [$trackingSession, $this->organization()]);
    }
}
