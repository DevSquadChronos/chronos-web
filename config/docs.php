<?php

declare(strict_types = 1);

/*
 * Documentation collections. Each collection is an independent doc set: a folder of markdown pages
 * (`<directory>/<NN-section>/<slug>.md`) served below a URL path. See resources/docs/README.md.
 *
 * - `title`       Shown in the docs header and as the heading in llms.txt.
 * - `path`        URL path the collection is served at, e.g. `docs` or `docs/api`. A collection may sit
 *                 below another one (`docs/api` below `docs`); do not give a page in the outer collection
 *                 the slug of an inner path segment, because the inner collection wins that URL.
 * - `directory`   Optional. Defaults to `resources/docs/<key>`.
 * - `description` Optional. Used in llms.txt.
 *
 * To add a doc set, add an entry here and drop its markdown into the folder. Collections appear in the
 * header switcher in the order listed.
 */
return [
    'collections' => [
        'system' => [
            'title'       => 'Documentation',
            'path'        => 'docs',
            'description' => 'How to use Chronos, install the desktop app and run Chronos on your own servers.',
        ],
        'api' => [
            'title'       => 'API Reference',
            'path'        => 'docs/api',
            'description' => 'Reference and guides for the external API.',
        ],
    ],
];
