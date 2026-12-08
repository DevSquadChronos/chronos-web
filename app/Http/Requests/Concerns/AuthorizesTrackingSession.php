<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;

/**
 * Authorizes a request scoped to a tracking session. When the session already exists the policy decides;
 * otherwise the user must have a pending submission for it and belong to the organization.
 */
trait AuthorizesTrackingSession
{
    public function authorize(): bool
    {
        $trackingSession = TrackingSession::query()->forClientSession($this->clientSessionId())->first();

        if ($trackingSession instanceof TrackingSession) {
            return $this->canUseTrackingSession($trackingSession);
        }

        return $this->hasPendingSession() && $this->user()->isMemberOf($this->organization());
    }

    public function clientSessionId(): string
    {
        /** @var string $clientSessionId */
        $clientSessionId = $this->route('clientSessionId');

        return $clientSessionId;
    }

    abstract public function organization(): Organization;

    abstract protected function canUseTrackingSession(TrackingSession $trackingSession): bool;

    /** Answers 404 when the user has no pending submission for the session; override to deny (403) instead. */
    protected function hasPendingSession(): bool
    {
        TrackingSubmission::query()->pendingSessionFor($this->clientSessionId(), $this->user()->id)->firstOrFail();

        return true;
    }
}
