<?php

declare(strict_types = 1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\ListPeopleTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\RecordsNeedingReviewTool;
use App\Mcp\Tools\TaskEstimatesTool;
use App\Mcp\Tools\TrackedTimeReportTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Chronos')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Read-only access to one Chronos organization's time tracking data, as the signed-in user.
    Every answer only covers what that user may see on the Chronos dashboards: people allowed to open the admin or team dashboard see the organization ("organization", for owners and admins) or the people on their projects ("projects", for managers); everyone else only sees their own time ("self").
    The "scope" field of each result tells which of these applies.
    Deactivated members and people who left the organization are left out of totals unless you ask for them with people_ids.
    Durations are in seconds; convert them to hours and minutes for people. Periods use the user's timezone, which every time result returns.
    Use list-projects and list-people first when a question names a project or a person, then pass their ids to the other tools.
    MARKDOWN)]
class ChronosServer extends Server
{
    protected array $tools = [
        ListProjectsTool::class,
        ListPeopleTool::class,
        TrackedTimeReportTool::class,
        TaskEstimatesTool::class,
        RecordsNeedingReviewTool::class,
    ];
}
