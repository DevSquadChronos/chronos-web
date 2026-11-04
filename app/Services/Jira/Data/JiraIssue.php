<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

readonly class JiraIssue
{
    public function __construct(
        public string $id,
        public string $key,
        public string $title,
        public ?string $description,
        public ?string $assigneeEmail,
        public ?string $reporterEmail,
        public ?int $estimateSeconds = null,
        public ?float $storyPoints = null,
    ) {}

    /** @param array<string, mixed> $issue */
    public static function fromArray(array $issue, ?string $storyPointsField = null): self
    {
        $fields   = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $assignee = is_array($fields['assignee'] ?? null) ? $fields['assignee'] : null;
        $reporter = is_array($fields['reporter'] ?? null) ? $fields['reporter'] : null;
        $storyPointsField ??= (string) config('jira.story_points_field');

        return new self(
            id: (string) $issue['id'],
            key: (string) $issue['key'],
            title: (string) ($fields['summary'] ?? ''),
            description: self::plainTextDescription($fields['description'] ?? null),
            assigneeEmail: is_string($assignee['emailAddress'] ?? null) ? $assignee['emailAddress'] : null,
            reporterEmail: is_string($reporter['emailAddress'] ?? null) ? $reporter['emailAddress'] : null,
            estimateSeconds: is_numeric($fields['timeoriginalestimate'] ?? null) ? (int) $fields['timeoriginalestimate'] : null,
            storyPoints: is_numeric($fields[$storyPointsField] ?? null) ? (float) $fields[$storyPointsField] : null,
        );
    }

    private static function plainTextDescription(mixed $description): ?string
    {
        if (is_string($description)) {
            return $description === '' ? null : $description;
        }

        if (!is_array($description)) {
            return null;
        }

        $lines = [];
        self::collectText($description, $lines);

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $node
     * @param array<int, string> $lines
     */
    private static function collectText(array $node, array &$lines): void
    {
        if (is_string($node['text'] ?? null)) {
            $lines[] = $node['text'];
        }

        $children = is_array($node['content'] ?? null) ? $node['content'] : [];

        foreach ($children as $child) {
            if (is_array($child)) {
                self::collectText($child, $lines);
            }
        }
    }
}
