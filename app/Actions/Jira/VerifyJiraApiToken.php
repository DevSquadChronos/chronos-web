<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Exceptions\Jira\JiraConnectionFailed;
use App\Support\JiraApi;
use Illuminate\Http\Client\ConnectionException;

class VerifyJiraApiToken
{
    /**
     * @return array{id: string, key: string, name: string}
     *
     * @throws JiraConnectionFailed
     */
    public function handle(string $site, string $email, string $apiToken, string $projectKey): array
    {
        try {
            $response = JiraApi::basicAuth($email, $apiToken)->get(JiraApi::projectUrl($site, $projectKey));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable(JiraApi::siteHost($site));
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->notFound()) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable(JiraApi::siteHost($site));
        }

        $id   = $response->json('id');
        $key  = $response->json('key');
        $name = $response->json('name');

        if (!is_scalar($id) || !is_string($key)) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        return [
            'id'   => (string) $id,
            'key'  => $key,
            'name' => is_string($name) ? $name : $key,
        ];
    }
}
