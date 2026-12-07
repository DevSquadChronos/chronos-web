<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Enums\Language;
use App\Models\Alert;

class FillAlertMessage
{
    /**
     * @param array{member?: string, task?: string, project?: string, hours?: int, percent?: int, estimate?: int, tracked?: int, idle?: int} $context
     */
    public function handle(Alert $alert, array $context, Language $language = Language::En): string
    {
        $replacements = [];

        foreach ($context as $key => $value) {
            $replacements['{' . $key . '}'] = match ($key) {
                'percent', 'idle'              => $value . '%',
                'hours', 'estimate', 'tracked' => $this->duration((int) $value),
                default                        => (string) $value,
            };
        }

        return strtr($alert->messageFor($language), $replacements);
    }

    private function duration(int $seconds): string
    {
        $hours   = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours > 0 && $minutes > 0) {
            return sprintf('%dh%02d', $hours, $minutes);
        }

        if ($hours > 0) {
            return $hours . 'h';
        }

        return $minutes . 'm';
    }
}
