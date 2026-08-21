<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\ProjectJiraLink;

class SelectJiraBoard
{
    public function handle(ProjectJiraLink $link, string $boardId, string $boardName): ProjectJiraLink
    {
        $link->update([
            'jira_board_id'   => $boardId,
            'jira_board_name' => $boardName,
        ]);

        return $link;
    }
}
