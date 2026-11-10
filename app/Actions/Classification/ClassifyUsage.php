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
     * @param 'apps'|'sites' $list
     * @param callable(string): bool $matches
     * @return UsageClassification
     */
    private function classifyBy(string $list, callable $matches): UsageClassification
    {
        foreach ([UsageClassification::Unproductive, UsageClassification::Productive] as $classification) {
            if ($this->groupMatches($classification, $list, $matches)) {
                return $classification;
            }
        }

        return UsageClassification::Neutral;
    }

    /**
     * @param UsageClassification $classification
     * @param 'apps'|'sites' $list
     * @param callable(string): bool $matches
     * @return bool
     */
    private function groupMatches(UsageClassification $classification, string $list, callable $matches): bool
    {
        /** @var array<string, array{sites: list<string>, apps: list<string>}> $categories */
        $categories = config()->array("usage_classification.$classification->value");

        return array_any($categories, fn(array $category): bool => array_any($category[$list], $matches));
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
