<?php

declare(strict_types = 1);

namespace App\Enums;

enum TrackingCommandOutcome: string
{
    case Started                 = 'started';
    case AlreadyRunning          = 'already_running';
    case Paused                  = 'paused';
    case AlreadyPaused           = 'already_paused';
    case UnknownTask             = 'unknown_task';
    case OtherOrganization       = 'other_organization';
    case ScreenRecordingRequired = 'screen_recording_required';
    case IdlePromptOpen          = 'idle_prompt_open';
    case Failed                  = 'failed';

    public function answers(TrackingCommandAction $action): bool
    {
        return match ($this) {
            self::Started, self::AlreadyRunning, self::UnknownTask, self::ScreenRecordingRequired => $action === TrackingCommandAction::Start,
            self::Paused, self::AlreadyPaused                                                     => $action === TrackingCommandAction::Pause,
            self::OtherOrganization, self::IdlePromptOpen, self::Failed                           => true,
        };
    }
}
