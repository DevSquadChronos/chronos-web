<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use App\Services\Jira\Support\JiraSite;

readonly class JiraCredentials
{
    private function __construct(
        public string $siteHost,
        public string $email,
        public string $apiToken,
    ) {}

    public static function make(string $site, string $email, string $apiToken): self
    {
        return new self(JiraSite::host($site), $email, $apiToken);
    }

    /** @param array{site: string, email: string, api_token: string} $data */
    public static function fromValidated(array $data): self
    {
        return self::make($data['site'], $data['email'], $data['api_token']);
    }

    public function siteUrl(): string
    {
        return JiraSite::url($this->siteHost);
    }
}
