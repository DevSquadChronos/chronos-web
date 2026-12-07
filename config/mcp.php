<?php

declare(strict_types = 1);

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | AI assistants register themselves as OAuth clients before people connect
    | them to Chronos. Only these hosts may receive the authorization code, so
    | a stranger's site cannot register itself and ask people to approve it.
    | http://localhost covers CLI clients such as Claude Code.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'https://chatgpt.com',
        'http://localhost',
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Custom Schemes
    |--------------------------------------------------------------------------
    |
    | Desktop clients like Cursor and VS Code use private-use URI schemes
    | (RFC 8252) for the redirect callback instead of HTTPS.
    |
    */

    'custom_schemes' => [
        'claude',
        'cursor',
        'vscode',
    ],

];
