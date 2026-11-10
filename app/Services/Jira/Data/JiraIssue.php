<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use Carbon\CarbonImmutable;
use Throwable;

readonly class JiraIssue
{
    private const int EPIC_HIERARCHY_LEVEL = 1;

    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public string $projectId,
        public ?float $estimatePoints,
        public ?CarbonImmutable $completedAt = null,
        public ?string $sprintId = null,
        public ?string $sprintName = null,
        public ?CarbonImmutable $sprintStartedAt = null,
        public ?string $epicKey = null,
        public ?string $epicName = null,
    ) {}

    /**
     * @param array<string, mixed> $issue
     * @param list<string> $storyPointFieldIds
     * @param list<string> $sprintFieldIds
     */
    public static function fromArray(array $issue, array $storyPointFieldIds, array $sprintFieldIds = []): self
    {
        $fields  = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $project = is_array($fields['project'] ?? null) ? $fields['project'] : [];
        $sprint  = self::lastSprint($fields, $sprintFieldIds);
        $epic    = self::epic($fields);

        return new self(
            id: (string) $issue['id'],
            key: (string) $issue['key'],
            name: (string) ($fields['summary'] ?? ''),
            projectId: (string) ($project['id'] ?? ''),
            estimatePoints: self::estimatePoints($fields, $storyPointFieldIds),
            completedAt: self::completedAt($fields),
            sprintId: isset($sprint['id']) && is_scalar($sprint['id']) ? (string) $sprint['id'] : null,
            sprintName: is_string($sprint['name'] ?? null) ? $sprint['name'] : null,
            sprintStartedAt: self::date($sprint['startDate'] ?? null),
            epicKey: is_string($epic['key'] ?? null) ? $epic['key'] : null,
            epicName: is_string($epic['fields']['summary'] ?? null) ? $epic['fields']['summary'] : null,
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

    /**
     * @param array<string, mixed> $fields
     */
    private static function completedAt(array $fields): ?CarbonImmutable
    {
        $isDone = is_array($fields['status'] ?? null)
            && is_array($fields['status']['statusCategory'] ?? null)
            && ($fields['status']['statusCategory']['key'] ?? null) === 'done';

        return $isDone ? self::date($fields['statuscategorychangedate'] ?? null) : null;
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $sprintFieldIds
     *
     * @return array<mixed>
     */
    private static function lastSprint(array $fields, array $sprintFieldIds): array
    {
        foreach ($sprintFieldIds as $fieldId) {
            $sprints = $fields[$fieldId] ?? null;

            if (is_array($sprints) && $sprints !== [] && is_array($last = end($sprints))) {
                return $last;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<mixed>
     */
    private static function epic(array $fields): array
    {
        $parent = $fields['parent'] ?? null;

        if (!is_array($parent) || ($parent['fields']['issuetype']['hierarchyLevel'] ?? null) !== self::EPIC_HIERARCHY_LEVEL) {
            return [];
        }

        return $parent;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
