<?php

declare(strict_types = 1);

namespace App\DTO\Tracking;

use Carbon\CarbonImmutable;

readonly class ScreenshotCaptureDTO
{
    public function __construct(
        public string          $disk,
        public string          $path,
        public CarbonImmutable $capturedAt,
        public int             $displayIndex,
        public string          $clientId,
    ) {}

    /**
     * @param array{
     *     disk: string,
     *     path: string,
     *     captured_at: string,
     *     display_index: int|string,
     *     client_id: string
     * } $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            $payload['disk'],
            $payload['path'],
            CarbonImmutable::parse($payload['captured_at']),
            (int) $payload['display_index'],
            $payload['client_id'],
        );
    }
}
