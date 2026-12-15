<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LandingController
{
    public function __invoke(): Response
    {
        return Inertia::render('welcome', [
            'repositoryUrl'      => config('landing.repository_url') ?: null,
            'desktopDownloadUrl' => config('landing.desktop_download_url') ?: null,
            'meta'               => [
                'title'       => __('Every hour, accounted for'),
                'description' => __('Open-source time tracking for teams: a desktop timer, Jira and Google Calendar, activity and screencasts, reports and alerts.'),
                'url'         => route('welcome'),
            ],
        ]);
    }
}
