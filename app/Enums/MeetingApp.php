<?php

declare(strict_types = 1);

namespace App\Enums;

enum MeetingApp: string
{
    case Zoom           = 'zoom';
    case MicrosoftTeams = 'microsoft_teams';
    case GoogleMeet     = 'google_meet';
    case SlackHuddle    = 'slack_huddle';
    case Discord        = 'discord';
    case Other          = 'other';
}
