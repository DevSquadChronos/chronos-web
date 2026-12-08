import { Building2, CalendarRange, Gauge, PenLine, Timer } from 'lucide-react';
import type { TFunction } from 'i18next';
import type { LucideIcon } from 'lucide-react';

export type McpStepValue = {
    readonly kind: 'line' | 'block';
    readonly value: string;
    readonly what: 'URL' | 'Command' | 'Configuration' | 'Header' | 'Prompt';
};

export type McpStep = {
    readonly label: string;
    readonly text?: string;
    readonly value?: McpStepValue;
};

export type McpAssistant = {
    readonly key: string;
    readonly label: string;
    readonly signIn: readonly McpStep[];
    readonly token: readonly McpStep[] | null;
};

export function mcpAssistants(
    t: TFunction,
    url: string,
    organizationSlug: string,
    hasToken: boolean,
): readonly McpAssistant[] {
    const firstPrompt = t('What can you do in Chronos for me?');
    const signIn: readonly McpStep[] = [
        {
            label: t('Sign in to Chronos'),
            text: t(
                'Use your usual Chronos account and check what the assistant can do.',
            ),
        },
        {
            label: t('Click Connect'),
            text: t('You go back to the assistant, ready to ask.'),
        },
    ];
    const ask: McpStep = {
        label: t('Ask it something'),
        text: t('Start with:'),
        value: { kind: 'line', value: firstPrompt, what: 'Prompt' },
    };
    const createToken: readonly McpStep[] = hasToken
        ? []
        : [
              {
                  label: t('Create a token'),
                  text: t(
                      'In Personal token, on this page. You see it once, so copy it.',
                  ),
              },
          ];
    const serverName = `chronos-${organizationSlug}`;
    const command = `claude mcp add --transport http ${serverName} ${url}`;
    const config = (headers: boolean) =>
        JSON.stringify(
            {
                mcpServers: {
                    [serverName]: headers
                        ? {
                              url,
                              headers: { Authorization: 'Bearer <token>' },
                          }
                        : { url },
                },
            },
            null,
            2,
        );

    return [
        {
            key: 'claude',
            label: 'Claude',
            signIn: [
                {
                    label: t('Add Chronos in Claude'),
                    text: t(
                        'In claude.ai or the desktop app, add a custom connector with this URL and click Connect.',
                    ),
                    value: { kind: 'line', value: url, what: 'URL' },
                },
                ...signIn,
                ask,
            ],
            token: null,
        },
        {
            key: 'chatgpt',
            label: 'ChatGPT',
            signIn: [
                {
                    label: t('Add Chronos in ChatGPT'),
                    text: t(
                        'Turn on Developer mode in settings, then add this URL as a custom connector. Custom connectors work only on chatgpt.com, not in the mobile app.',
                    ),
                    value: { kind: 'line', value: url, what: 'URL' },
                },
                ...signIn,
                ask,
            ],
            token: null,
        },
        {
            key: 'claude-code',
            label: 'Claude Code',
            signIn: [
                {
                    label: t('Run this command'),
                    value: { kind: 'line', value: command, what: 'Command' },
                },
                {
                    label: t('Run /mcp'),
                    text: t(
                        'In Claude Code, pick {{serverName}} and choose Authenticate. Your browser opens.',
                        { serverName },
                    ),
                },
                ...signIn,
                ask,
            ],
            token: [
                ...createToken,
                {
                    label: t('Run this command with your token'),
                    value: {
                        kind: 'line',
                        value: `${command} --header "Authorization: Bearer <token>"`,
                        what: 'Command',
                    },
                },
                ask,
            ],
        },
        {
            key: 'cursor',
            label: 'Cursor',
            signIn: [
                {
                    label: t('Add the server to Cursor’s mcp.json'),
                    value: {
                        kind: 'block',
                        value: config(false),
                        what: 'Configuration',
                    },
                },
                ...signIn,
                ask,
            ],
            token: [
                ...createToken,
                {
                    label: t('Add this to mcp.json with your token'),
                    value: {
                        kind: 'block',
                        value: config(true),
                        what: 'Configuration',
                    },
                },
                ask,
            ],
        },
        {
            key: 'other',
            label: t('Other clients'),
            signIn: [
                {
                    label: t('Add the server URL as a remote MCP server'),
                    text: t('In VS Code or any client that supports sign-in.'),
                    value: { kind: 'line', value: url, what: 'URL' },
                },
                ...signIn,
                ask,
            ],
            token: [
                ...createToken,
                {
                    label: t('Use the server URL with this header'),
                    text: t(
                        'In any client that accepts a remote (Streamable HTTP) server, such as Windsurf. Claude Desktop needs the mcp-remote bridge.',
                    ),
                    value: {
                        kind: 'line',
                        value: 'Authorization: Bearer <token>',
                        what: 'Header',
                    },
                },
                ask,
            ],
        },
    ];
}

export type McpToolArea = {
    readonly name: string;
    readonly tools: readonly {
        readonly name: string;
        readonly description: string;
        readonly type: 'read' | 'write';
    }[];
};

export type McpLimit = {
    readonly icon: LucideIcon;
    readonly title: string;
    readonly body: string;
};

export type McpTroubleshootingEntry = {
    readonly title: string;
    readonly body: string;
};

export const mcpHowItWorks: readonly {
    readonly label: string;
    readonly description: string;
}[] = [
    {
        label: 'Add the server',
        description: 'Paste the {{organization}} URL into your assistant.',
    },
    {
        label: 'Sign in to Chronos',
        description: 'Your assistant opens the sign-in in your browser.',
    },
    {
        label: 'It gets a token',
        description:
            'Lasts 1 hour and renews itself for 30 days. Scope: mcp:use.',
    },
    {
        label: 'It picks a tool',
        description: 'It calls the Chronos tool that fits your request.',
    },
    {
        label: 'Chronos answers as you',
        description: 'You only get data you can already see.',
    },
];

export const mcpToolAreas: readonly McpToolArea[] = [
    {
        name: 'Timer',
        tools: [
            {
                name: 'get-timer',
                description:
                    'Whether your timer is running or paused, on which task, and the time tracked so far.',
                type: 'read',
            },
            {
                name: 'start-timer',
                description:
                    'Starts your timer on a task in the desktop app. A task already running in this organization is paused first.',
                type: 'write',
            },
            {
                name: 'pause-timer',
                description:
                    'Pauses your running timer in the desktop app. The time so far is kept.',
                type: 'write',
            },
        ],
    },
    {
        name: 'Time entries',
        tools: [
            {
                name: 'list-time-entries',
                description: 'Lists your time entries for one day.',
                type: 'read',
            },
            {
                name: 'edit-time-entry',
                description:
                    'Changes the start, end or task of one of your entries, with a reason, under the same rules as Edit Time.',
                type: 'write',
            },
        ],
    },
    {
        name: 'Projects, tasks and people',
        tools: [
            {
                name: 'list-projects',
                description: 'Lists the projects you can see, with their ids.',
                type: 'read',
            },
            {
                name: 'list-my-tasks',
                description:
                    'Lists the tasks you can start a timer on, with their ids.',
                type: 'read',
            },
            {
                name: 'list-people',
                description:
                    'Lists the members whose time you can see, with their roles.',
                type: 'read',
            },
        ],
    },
    {
        name: 'Reports and review',
        tools: [
            {
                name: 'tracked-time-report',
                description:
                    'Tracked time for a period, by person, project, task, day or week. Can include idle and meeting time.',
                type: 'read',
            },
            {
                name: 'records-needing-review',
                description:
                    'Records that may need a review: high idle, days with no time, manual entries and long entries.',
                type: 'read',
            },
            {
                name: 'task-effort-vs-estimate',
                description: 'Tracked effort vs estimate per task.',
                type: 'read',
            },
        ],
    },
];

export const mcpLimits: readonly McpLimit[] = [
    {
        icon: Gauge,
        title: '120 calls per minute per person',
        body: 'Past that, your assistant gets “Too many requests” for a minute. Changes are limited to 20 per minute.',
    },
    {
        icon: Timer,
        title: 'Tokens expire',
        body: 'Sign-in tokens renew on their own; after 30 days without use you sign in again. Personal tokens last {{tokenDays}} days.',
    },
    {
        icon: PenLine,
        title: 'Write tools act as you',
        body: 'Starting or pausing your timer and editing your entries show up in Chronos under your name. Starting and pausing need the desktop app open. Approvals stay in the app.',
    },
    {
        icon: Building2,
        title: 'One organization per connection',
        body: 'It works only in the organization in its URL. For another one, add its URL as a second connection.',
    },
    {
        icon: CalendarRange,
        title: 'Up to 45 days per call',
        body: 'Reports and reviews cover 45 days at most. Ask for longer ranges in parts.',
    },
];

export const mcpTroubleshooting: readonly McpTroubleshootingEntry[] = [
    {
        title: 'My assistant can’t find the Chronos tools',
        body: 'Check that the URL ends with your organization, exactly as above, then sign in again. A new token loads the tool list.',
    },
    {
        title: 'Calls are refused after signing in',
        body: 'If your organization requires two-factor authentication, Chronos refuses your assistant’s calls until you turn it on in your Chronos account. Then just ask again; you don’t need to sign in again.',
    },
    {
        title: 'A tool I expected is missing',
        body: 'Assistants can work with your timer, time entries and tasks, and read projects, people, reports and records to review. Approvals are done in Chronos.',
    },
    {
        title: 'A tool returns an empty list',
        body: 'You only get what you can see in the web app. Check that the period is 45 days or less, and that you belong to the project or manage the person.',
    },
    {
        title: 'My token stopped working',
        body: 'Personal tokens last {{tokenDays}} days, and a new token replaces the old one. Create a token and paste it into every assistant that used the old one.',
    },
    {
        title: '“Too many requests”',
        body: 'Your assistant made more than 120 calls in a minute. Wait a minute and ask again, or ask for a narrower range.',
    },
];
