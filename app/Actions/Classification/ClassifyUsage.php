<?php

declare(strict_types = 1);

namespace App\Actions\Classification;

use App\Enums\UsageClassification;
use App\Enums\UsageKind;

class ClassifyUsage
{
    public function handle(UsageKind $kind, ?string $identifier): UsageClassification
    {
        $normalized = str()->of($identifier ?? '')->trim()->lower()->toString();

        if ($normalized === '') {
            return UsageClassification::Neutral;
        }

        return match ($kind) {
            UsageKind::Application => $this->classifyApplication($normalized),
            UsageKind::Website     => $this->classifyWebsite($this->hostOf($normalized)),
        };
    }

    private function classifyApplication(string $name): UsageClassification
    {
        return $this->classifyBy('apps', fn(string $listed): bool => $listed === $name);
    }

    private function classifyWebsite(string $host): UsageClassification
    {
        if ($host === '') {
            return UsageClassification::Neutral;
        }

        return $this->classifyBy('sites', fn(string $domain): bool => $host === $domain || str()->of($host)->endsWith(".$domain"));
    }

    /**
     * The most specific (longest) matching entry across both groups wins, so a listed
     * subdomain overrides its parent domain regardless of the group it belongs to.
     *
     * @param 'apps'|'sites' $list
     * @param callable(string): bool $matches
     * @return UsageClassification
     */
    private function classifyBy(string $list, callable $matches): UsageClassification
    {
        $unproductiveLength = $this->longestMatchLength(UsageClassification::Unproductive, $list, $matches);
        $productiveLength   = $this->longestMatchLength(UsageClassification::Productive, $list, $matches);

        if ($unproductiveLength === 0 && $productiveLength === 0) {
            return UsageClassification::Neutral;
        }

        return $productiveLength > $unproductiveLength ? UsageClassification::Productive : UsageClassification::Unproductive;
    }

    /**
     * @param UsageClassification $classification
     * @param 'apps'|'sites' $list
     * @param callable(string): bool $matches
     * @return int Length of the longest matching entry, or 0 when nothing matches.
     */
    private function longestMatchLength(UsageClassification $classification, string $list, callable $matches): int
    {
        /** @var array<string, array{sites: list<string>, apps: list<string>}> $categories */
        $categories = config()->array("usage_classification.$classification->value");

        $lengths = [0];

        foreach ($categories as $category) {
            foreach (array_filter($category[$list], $matches) as $entry) {
                $lengths[] = str()->length($entry);
            }
        }

        return max($lengths);
    }

    private function hostOf(string $site): string
    {
        $candidate = str()->of($site)->contains('://') ? $site : "//$site";
        $host      = parse_url($candidate, PHP_URL_HOST);

        if (!is_string($host)) {
            return '';
        }

        return str()->of($host)->rtrim('.')->chopStart('www.')->toString();
    }
}
