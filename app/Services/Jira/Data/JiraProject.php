<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Http\Client\Response;

readonly class JiraProject
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
    ) {}

    /**
     * Build a project from a Jira API payload.
     *
     * @throws JiraConnectionFailed when the payload is not a project we can use
     */
    public static function fromResponse(Response $response, string $projectKey): self
    {
        $id   = $response->json('id');
        $key  = $response->json('key');
        $name = $response->json('name');

        if (!is_scalar($id) || !is_string($key)) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        return new self(
            id: (string) $id,
            key: $key,
            name: is_string($name) ? $name : $key,
        );
    }
}
