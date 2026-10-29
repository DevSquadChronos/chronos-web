<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;

class ResolveStoryPointsField
{
    /** Field names Jira uses for the story-point estimate, most specific first. */
    private const array CANDIDATE_NAMES = ['Story point estimate', 'Story Points', 'Story point'];

    public function __construct(private readonly JiraService $jira) {}

    /**
     * The Jira field id that holds story points for this connection. Discovered
     * from the site's field catalog and cached on the connection; falls back to
     * the configured default when discovery is not possible, without caching the
     * fallback so a later sync can still detect it.
     */
    public function handle(JiraConnection $connection): string
    {
        if (is_string($connection->story_points_field_id) && $connection->story_points_field_id !== '') {
            return $connection->story_points_field_id;
        }

        $detected = $this->detect($connection);

        if ($detected !== null) {
            $connection->forceFill(['story_points_field_id' => $detected])->save();

            return $detected;
        }

        return (string) config('jira.story_points_field');
    }

    private function detect(JiraConnection $connection): ?string
    {
        $credentials = JiraCredentials::make($connection->site_url, $connection->email, $connection->api_token);

        try {
            $fields = $this->jira->fetchFields($credentials);
        } catch (JiraConnectionFailed) {
            return null;
        }

        foreach (self::CANDIDATE_NAMES as $candidate) {
            foreach ($fields as $field) {
                if (mb_strtolower($field['name']) === mb_strtolower($candidate)) {
                    return $field['id'];
                }
            }
        }

        return null;
    }
}
