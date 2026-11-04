<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

readonly class JiraIssue
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public string $projectId,
        public ?float $estimatePoints,
    ) {}

    /**
     * @param array<string, mixed> $issue
     * @param list<string> $storyPointFieldIds
     */
    public static function fromArray(array $issue, array $storyPointFieldIds): self
    {
        $fields  = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $project = is_array($fields['project'] ?? null) ? $fields['project'] : [];

        return new self(
            id: (string) $issue['id'],
            key: (string) $issue['key'],
            name: (string) ($fields['summary'] ?? ''),
            projectId: (string) ($project['id'] ?? ''),
            estimatePoints: self::estimatePoints($fields, $storyPointFieldIds),
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $storyPointFieldIds
     */
    private static function estimatePoints(array $fields, array $storyPointFieldIds): ?float
    {
        foreach ($storyPointFieldIds as $fieldId) {
            if (is_int($fields[$fieldId] ?? null) || is_float($fields[$fieldId] ?? null)) {
                return (float) $fields[$fieldId];
            }
        }

        return null;
    }
}
