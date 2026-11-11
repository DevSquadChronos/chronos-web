<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Classification\ClassifyUsage;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\UsageClassification;
use App\Enums\UsageKind;
use App\Models\AppUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ranks the apps and sites the workspace classifies as unproductive, for the "Unproductive apps & sites" chart.
 *
 * - only apps and sites classified as unproductive;
 * - one entry per app or site, merged across spellings (case, scheme, "www.");
 * - at most five entries, ordered by seconds descending then name;
 * - samples captured inside the window, for the given people only, scoped to the current organization;
 * - `[]` means available with nothing found.
 */
class RankUnproductiveUsage
{
    private const int LIMIT = 5;

    public function __construct(private readonly ClassifyUsage $classifyUsage) {}

    /**
     * @param array<int, int> $userIds
     * @return ?array<int, array{key: string, kind: 'website'|'application', name: string, seconds: int}>
     */
    public function handle(array $userIds, DashboardWindowDTO $window): ?array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = AppUsage::query()
            ->whereHas('trackingSession', fn(Builder $sessions) => $sessions->whereIn('user_id', $userIds))
            ->where('captured_at', '>=', $window->from)
            ->where('captured_at', '<', $window->to)
            ->groupBy('kind', 'identifier')
            ->select(['kind', 'identifier', DB::raw('SUM(seconds) as total_seconds')])
            ->orderByDesc('total_seconds')
            ->get();

        $merged = [];

        foreach ($rows as $row) {
            if ($this->classifyUsage->handle($row->kind, $row->identifier) !== UsageClassification::Unproductive) {
                continue;
            }

            $name = $this->normalizedName($row->kind, $row->identifier);
            $key  = "{$row->kind->value}:" . str()->of($name)->lower()->toString();

            $merged[$key] ??= ['key' => $key, 'kind' => $row->kind->value, 'name' => $name, 'seconds' => 0];
            $merged[$key]['seconds'] += (int) $row->getAttribute('total_seconds');
        }

        usort($merged, fn(array $left, array $right): int => [$right['seconds'], $left['name']] <=> [$left['seconds'], $right['name']]);

        return array_slice($merged, 0, self::LIMIT);
    }

    private function normalizedName(UsageKind $kind, string $identifier): string
    {
        return match ($kind) {
            UsageKind::Website     => $this->classifyUsage->hostOf(str()->of($identifier)->trim()->lower()->toString()),
            UsageKind::Application => str()->trim($identifier),
        };
    }
}
