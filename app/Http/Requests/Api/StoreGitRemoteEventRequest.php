<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\GitRemoteAction;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGitRemoteEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('store', [GitRemoteEvent::class, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $changed = GitRemoteAction::Changed->value;

        return [
            'client_event_id' => ['required', 'uuid'],
            'action'          => ['required', Rule::enum(GitRemoteAction::class)],
            'repository_path' => ['required', 'string', 'max:4096', 'starts_with:/'],
            'remote_name'     => ['required', 'string', 'max:255'],
            'url'             => ['required', 'string', 'max:2048'],
            'previous_url'    => ['nullable', 'string', 'max:2048', 'required_if:action,' . $changed, 'prohibited_unless:action,' . $changed, 'different:url'],
            'occurred_at'     => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'computer_name'   => ['nullable', 'string', 'max:255'],
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function clientEventId(): string
    {
        return $this->string('client_event_id')->toString();
    }

    public function computerName(): ?string
    {
        $computerName = $this->validated('computer_name');

        return is_string($computerName) && $computerName !== '' ? $computerName : null;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->date('occurred_at', 'Y-m-d\TH:i:sP')->toImmutable()->utc();
    }

    /**
     * @return array{action: GitRemoteAction, repository_path: string, remote_name: string, url: string, previous_url: ?string}
     */
    public function eventAttributes(): array
    {
        return [
            'action'          => $this->enum('action', GitRemoteAction::class),
            'repository_path' => $this->string('repository_path')->toString(),
            'remote_name'     => $this->string('remote_name')->toString(),
            'url'             => $this->string('url')->toString(),
            'previous_url'    => $this->validated('previous_url'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(['url', 'previous_url'])
            ->filter(fn(string $key) => is_string($this->input($key)))
            ->mapWithKeys(fn(string $key) => [$key => $this->withoutCredentials($this->input($key))])
            ->all());
    }

    /**
     * Strip the userinfo the desktop app may have left in a remote URL, so credentials are
     * never validated, stored or echoed back. For `scheme://user:password@host/...` URLs the
     * whole userinfo is dropped, except for ssh, where the username is kept and only the
     * password goes. scp-like (`git@host:path`) and local remotes carry no password slot and
     * are returned unchanged.
     */
    private function withoutCredentials(string $url): string
    {
        return (string) preg_replace_callback(
            '~^([a-z][a-z0-9+.\-]*://)([^/@]*)@~i',
            function (array $matches): string {
                $scheme = mb_strtolower($matches[1]);

                if (!in_array($scheme, ['ssh://', 'git+ssh://'], true)) {
                    return $matches[1];
                }

                return $matches[1] . strtok($matches[2], ':') . '@';
            },
            $url,
        );
    }
}
