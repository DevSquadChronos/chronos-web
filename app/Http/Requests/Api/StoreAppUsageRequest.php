<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\UsageKind;
use App\Http\Requests\Concerns\AuthorizesTrackingSession;
use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\AppUsage;
use App\Models\TrackingSession;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAppUsageRequest extends FormRequest
{
    use AuthorizesTrackingSession;
    use ResolvesRouteOrganization;

    private const int MAX_ENTRIES = 50;

    private const int MAX_SECONDS = 3600;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'captured_at'          => ['required', 'date_format:' . DateFormat::ISO_8601_OFFSET],
            'entries'              => ['required', 'array', 'min:1', 'max:' . self::MAX_ENTRIES],
            'entries.*.kind'       => ['required', Rule::enum(UsageKind::class)],
            'entries.*.identifier' => ['required', 'string', 'max:255'],
            'entries.*.seconds'    => ['required', 'integer', 'min:1', 'max:' . self::MAX_SECONDS],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->rejectNonDomainSites($validator);
                $this->rejectRepeatedEntries($validator);
            },
        ];
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', DateFormat::ISO_8601_OFFSET)->toImmutable();
    }

    /** @return list<array{kind: string, identifier: string, seconds: int}> */
    public function entries(): array
    {
        return array_map(
            fn(array $entry): array => [
                'kind'       => (string) $entry['kind'],
                'identifier' => (string) $entry['identifier'],
                'seconds'    => (int) $entry['seconds'],
            ],
            array_values($this->validatedEntries()),
        );
    }

    protected function prepareForValidation(): void
    {
        $entries = $this->input('entries');

        if (!is_array($entries)) {
            return;
        }

        $this->merge(['entries' => array_map(fn(mixed $entry): mixed => $this->withNormalizedIdentifier($entry), $entries)]);
    }

    protected function canUseTrackingSession(TrackingSession $trackingSession): bool
    {
        return $this->user()->can('store', [AppUsage::class, $trackingSession, $this->organization()]);
    }

    private function rejectNonDomainSites(Validator $validator): void
    {
        foreach ($this->validatedEntries() as $index => $entry) {
            $isWebsite = $entry['kind'] === UsageKind::Website->value;

            if ($isWebsite && str()->of((string) $entry['identifier'])->isMatch('/[\/?#@:\s]/')) {
                $validator->errors()->add("entries.$index.identifier", __('A site must be a bare domain, without scheme, port, path, query or credentials.'));
            }
        }
    }

    private function rejectRepeatedEntries(Validator $validator): void
    {
        $keys = array_map(fn(array $entry): string => $entry['kind'] . '|' . $entry['identifier'], $this->validatedEntries());

        if (collect($keys)->duplicates()->isNotEmpty()) {
            $validator->errors()->add('entries', __('The same app or site is listed more than once.'));
        }
    }

    private function withNormalizedIdentifier(mixed $entry): mixed
    {
        $identifier = data_get($entry, 'identifier');

        if (!is_array($entry) || !is_string($identifier)) {
            return $entry;
        }

        return [...$entry, 'identifier' => str()->of($identifier)->trim()->lower()->toString()];
    }

    /**
     * Only called once the base rules passed, so every entry has the shape the rules require.
     *
     * @return array<int, array{kind: string, identifier: string, seconds: int|string}>
     */
    private function validatedEntries(): array
    {
        /** @var array<int, array{kind: string, identifier: string, seconds: int|string}> */
        return $this->input('entries', []);
    }
}
