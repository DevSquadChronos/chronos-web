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

const firstPrompt = 'What can you do in Chronos for me?';

export function mcpAssistants(
    url: string,
    hasToken: boolean,
): readonly McpAssistant[] {
    const signIn: readonly McpStep[] = [
        {
            label: 'Sign in to Chronos',
            text: 'Use your usual Chronos account and check what the assistant can do.',
        },
        {
            label: 'Click Connect',
            text: 'You go back to the assistant, ready to ask.',
        },
    ];
    const ask: McpStep = {
        label: 'Ask it something',
        text: 'Start with:',
        value: { kind: 'line', value: firstPrompt, what: 'Prompt' },
    };
    const createToken: readonly McpStep[] = hasToken
        ? []
        : [
              {
                  label: 'Create a token',
                  text: 'In Personal token, on this page. You see it once, so copy it.',
              },
          ];
    const command = `claude mcp add --transport http chronos ${url}`;
    const config = (headers: boolean) =>
        JSON.stringify(
            {
                mcpServers: {
                    chronos: headers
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
                    label: 'Add Chronos in Claude',
                    text: 'In claude.ai or the desktop app, add a custom connector with this URL and click Connect.',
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
                    label: 'Add Chronos in ChatGPT',
                    text: 'Turn on Developer mode in settings, then add this URL as a custom connector. Custom connectors work only on chatgpt.com, not in the mobile app.',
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
                    label: 'Run this command',
                    value: { kind: 'line', value: command, what: 'Command' },
                },
                {
                    label: 'Run /mcp',
                    text: 'In Claude Code, pick chronos and choose Authenticate. Your browser opens.',
                },
                ...signIn,
                ask,
            ],
            token: [
                ...createToken,
                {
                    label: 'Run this command with your token',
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
                    label: 'Add the server to Cursor’s mcp.json',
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
                    label: 'Add this to mcp.json with your token',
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
            label: 'Other clients',
            signIn: [
                {
                    label: 'Add the server URL as a remote MCP server',
                    text: 'In VS Code or any client that supports sign-in.',
                    value: { kind: 'line', value: url, what: 'URL' },
                },
                ...signIn,
                ask,
            ],
            token: [
                ...createToken,
                {
                    label: 'Use the server URL with this header',
                    text: 'In any client that accepts a remote (Streamable HTTP) server, such as Windsurf. Claude Desktop needs the mcp-remote bridge.',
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
