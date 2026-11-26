<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportEntity: string
{
    case User          = 'user';
    case Project       = 'project';
    case Task          = 'task';
    case TimeEntry     = 'time_entry';
    case ProjectMember = 'project_member';
}
