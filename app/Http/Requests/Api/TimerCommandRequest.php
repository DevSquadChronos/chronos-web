<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingCommand;
use Illuminate\Foundation\Http\FormRequest;

class TimerCommandRequest extends FormRequest
{
    private ?TrackingCommand $command = null;

    /**
     * Only a desktop app signed in with its own token can take commands.
     */
    public function authorize(): bool
    {
        return $this->bearerToken() !== null && $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /**
     * The desktop session token, which tells one desktop app of the member from another.
     */
    public function tokenId(): int
    {
        return (int) $this->user()->currentAccessToken()->getKey();
    }

    /**
     * The caller's own command. Another member's is never found.
     */
    public function command(): TrackingCommand
    {
        return $this->command ??= TrackingCommand::query()
            ->whereKey((int) $this->route('commandId'))
            ->where('user_id', $this->user()->id)
            ->firstOrFail();
    }
}
