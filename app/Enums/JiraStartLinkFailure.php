<?php

declare(strict_types = 1);

namespace App\Enums;

use Symfony\Component\HttpFoundation\Response;

/**
 * Why a Jira start link cannot hand a task to the desktop app.
 */
enum JiraStartLinkFailure: string
{
    case NotFound        = 'not_found';
    case NotMember       = 'not_member';
    case JiraUnavailable = 'jira_unavailable';

    public function status(): int
    {
        return match ($this) {
            self::NotFound        => Response::HTTP_NOT_FOUND,
            self::NotMember       => Response::HTTP_FORBIDDEN,
            self::JiraUnavailable => Response::HTTP_SERVICE_UNAVAILABLE,
        };
    }
}
