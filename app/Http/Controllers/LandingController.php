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
            'desktopDownloadUrl' => config('services.chronos_app.download_url') ?: null,
            'meta'               => [
                'title'       => __('Every hour, accounted for'),
                'description' => __('Chronos is a source-available (Apache License 2.0 with the Commons Clause), self-hosted time tracker by DevSquad: a macOS menu-bar timer and a web app on your own server.'),
                'url'         => route('welcome'),
            ],
        ]);
    }
}
