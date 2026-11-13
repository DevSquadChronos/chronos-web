<?php

declare(strict_types = 1);

/*
|--------------------------------------------------------------------------
| Predefined usage classification
|--------------------------------------------------------------------------
|
| The single, product-owned definition of which apps and sites are
| Productive or Unproductive. It is the same for every workspace and cannot
| be changed by admins. An app or site listed in neither group is Neutral.
|
| Rules for entries (guarded by tests/Feature/Classification/UsageCatalogTest):
| - sites: registrable domain, lowercase, no scheme, path, port or "www.";
|   the classification also applies to the domain's subdomains.
| - apps: application name, lowercase, trimmed; matched exactly.
| - an entry belongs to exactly one category across both groups.
|
| The entries below are a starting set awaiting product-owner confirmation.
|
| @var array{
|     productive: array<string, array{sites: list<string>, apps: list<string>}>,
|     unproductive: array<string, array{sites: list<string>, apps: list<string>}>
| }
*/

return [
    'unproductive' => [
        'social-media' => [
            'sites' => ['facebook.com', 'instagram.com', 'x.com', 'twitter.com', 'tiktok.com', 'reddit.com', 'snapchat.com', 'pinterest.com'],
            'apps'  => ['facebook', 'instagram', 'tiktok', 'snapchat', 'whatsapp', 'telegram'],
        ],
        'streaming' => [
            'sites' => ['youtube.com', 'netflix.com', 'twitch.tv', 'primevideo.com', 'disneyplus.com', 'hulu.com', 'spotify.com', 'music.apple.com', 'deezer.com'],
            'apps'  => ['netflix', 'spotify', 'apple music', 'apple tv', 'vlc', 'twitch'],
        ],
        'games' => [
            'sites' => ['steampowered.com', 'epicgames.com', 'roblox.com', 'miniclip.com', 'chess.com'],
            'apps'  => ['steam', 'epic games launcher', 'battle.net', 'minecraft', 'league of legends', 'roblox'],
        ],
        'online-shopping' => [
            'sites' => ['amazon.com', 'ebay.com', 'aliexpress.com', 'shopee.com', 'mercadolivre.com.br', 'etsy.com'],
            'apps'  => [],
        ],
        'news' => [
            'sites' => ['cnn.com', 'bbc.com', 'nytimes.com', 'g1.globo.com', 'uol.com.br', 'foxnews.com'],
            'apps'  => [],
        ],
    ],

    'productive' => [
        'development-tools' => [
            'sites' => ['github.com', 'gitlab.com', 'bitbucket.org', 'stackoverflow.com', 'laravel.com', 'php.net', 'aws.amazon.com', 'developers.facebook.com'],
            'apps'  => ['phpstorm', 'webstorm', 'visual studio code', 'intellij idea', 'terminal', 'iterm2', 'docker desktop', 'postman', 'tableplus'],
        ],
        'office-documents' => [
            'sites' => ['docs.google.com', 'sheets.google.com', 'drive.google.com', 'office.com', 'notion.so'],
            'apps'  => ['microsoft word', 'microsoft excel', 'microsoft powerpoint', 'pages', 'numbers', 'keynote', 'notion'],
        ],
        'work-communication' => [
            'sites' => ['slack.com', 'meet.google.com', 'zoom.us', 'teams.microsoft.com', 'mail.google.com', 'outlook.office.com'],
            'apps'  => ['slack', 'zoom.us', 'microsoft teams', 'mail', 'microsoft outlook'],
        ],
        'project-management' => [
            'sites' => ['atlassian.net', 'jira.com', 'trello.com', 'asana.com', 'linear.app', 'monday.com'],
            'apps'  => ['jira', 'trello', 'asana', 'linear'],
        ],
    ],
];
