<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use App\Enums\JiraSprintState;
use Carbon\CarbonImmutable;
use Throwable;

readonly class JiraIssue
{
    /** Epics sit on level 1 and the issue types above them (initiatives and up) on higher levels; none of them is workable. */
    private const int EPIC_HIERARCHY_LEVEL = 1;

    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public string $projectId,
        public ?float $estimatePoints,
        public ?CarbonImmutable $completedAt = null,
        public ?JiraSprint $sprint = null,
        public ?string $issueType = null,
        public bool $isEpic = false,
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
        $fields      = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $project     = is_array($fields['project'] ?? null) ? $fields['project'] : [];
        $epic        = self::epic($fields);
        $type        = is_array($fields['issuetype'] ?? null) ? $fields['issuetype'] : [];
        $completedAt = self::completedAt($fields);

        return new self(
            id: (string) $issue['id'],
            key: (string) $issue['key'],
            name: (string) ($fields['summary'] ?? ''),
            projectId: (string) ($project['id'] ?? ''),
            estimatePoints: self::estimatePoints($fields, $storyPointFieldIds),
            completedAt: $completedAt,
            sprint: self::chooseSprint(self::sprints($fields, $sprintFieldIds), !is_null($completedAt)),
            issueType: is_string($type['name'] ?? null) ? $type['name'] : null,
            isEpic: is_int($type['hierarchyLevel'] ?? null) && $type['hierarchyLevel'] >= self::EPIC_HIERARCHY_LEVEL,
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
     * @return list<JiraSprint>
     */
    public static function sprints(array $fields, array $sprintFieldIds): array
    {
        $sprints = [];

        foreach ($sprintFieldIds as $fieldId) {
            foreach (is_array($fields[$fieldId] ?? null) ? $fields[$fieldId] : [] as $sprint) {
                if (is_array($sprint) && isset($sprint['id']) && is_scalar($sprint['id'])) {
                    $sprints[] = new JiraSprint(
                        id: (string) $sprint['id'],
                        name: is_string($sprint['name'] ?? null) ? $sprint['name'] : '',
                        state: JiraSprintState::fromJira($sprint['state'] ?? null),
                        startedAt: self::date($sprint['startDate'] ?? null),
                        endedAt: self::date($sprint['endDate'] ?? null),
                    );
                }
            }
        }

        return $sprints;
    }

    /**
     * An issue belongs to one sprint: its active one, else its future one, else (only once done) its most recent closed one.
     * An open issue whose sprints are all closed belongs to none, so it lands in the backlog.
     *
     * @param list<JiraSprint> $sprints
     */
    private static function chooseSprint(array $sprints, bool $done): ?JiraSprint
    {
        $active = self::oldestFirst($sprints, JiraSprintState::Active, 'startedAt');

        if ($active !== []) {
            return end($active);
        }

        $future = self::oldestFirst($sprints, JiraSprintState::Future, 'startedAt');

        if ($future !== []) {
            return $future[0];
        }

        $closed = self::oldestFirst($sprints, JiraSprintState::Closed, 'endedAt');

        return $done && $closed !== [] ? end($closed) : null;
    }

    /**
     * The sprints in the state, ordered by the given date and then by id, oldest first.
     *
     * @param list<JiraSprint> $sprints
     * @param 'startedAt'|'endedAt' $date
     *
     * @return list<JiraSprint>
     */
    private static function oldestFirst(array $sprints, JiraSprintState $state, string $date): array
    {
        $inState = array_values(array_filter($sprints, fn(JiraSprint $sprint): bool => $sprint->state === $state));

        usort($inState, fn(JiraSprint $first, JiraSprint $second): int => self::sortKey($first, $date) <=> self::sortKey($second, $date));

        return $inState;
    }

    /**
     * @param JiraSprint $sprint
     * @param 'startedAt'|'endedAt' $date
     *
     * @return array{0: int, 1: int}
     */
    private static function sortKey(JiraSprint $sprint, string $date): array
    {
        return [$sprint->{$date}?->getTimestamp() ?? 0, (int) $sprint->id];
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
