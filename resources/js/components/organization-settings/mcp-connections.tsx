import { useTranslation } from 'react-i18next';
import { CopyField } from '@/components/organization-settings/mcp-token-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

export type McpConnection = {
    readonly id: string;
    readonly name: string;
    readonly connectedAt: string | null;
    readonly lastUsedAt: string | null;
};

type Props = {
    readonly serverUrl: string;
    readonly connections: readonly McpConnection[];
    readonly canManage: boolean;
    readonly formatDate: (date: string) => string;
    readonly formatLastUsed: (date: string | null) => string;
    readonly onDisconnect: (connection: McpConnection) => void;
};

export default function McpConnections({
    serverUrl,
    connections,
    canManage,
    formatDate,
    formatLastUsed,
    onDisconnect,
}: Props) {
    const { t } = useTranslation();

    return (
        <Card>
            <CardContent className="flex flex-col gap-5">
                <div className="flex flex-col gap-1.5">
                    <h2 className="font-semibold">
                        {t('AI assistant connections')}
                    </h2>
                    <p className="text-sm text-pretty text-muted-foreground">
                        {t(
                            'To connect claude.ai, ChatGPT or another assistant, add this server URL as a custom connector and sign in to Chronos. Tools that cannot sign in can use a token instead.',
                        )}
                    </p>
                </div>

                <CopyField
                    id="mcp-connections-server-url"
                    label={t('Server URL')}
                    value={serverUrl}
                />

                {connections.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No assistants connected yet.')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {connections.map((connection) => (
                            <li
                                key={connection.id}
                                className="flex items-center justify-between gap-3 px-4 py-3"
                            >
                                <div className="flex min-w-0 flex-col gap-0.5">
                                    <span className="truncate text-sm font-medium">
                                        {connection.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {connection.connectedAt === null
                                            ? t('Last active {{lastUsed}}', {
                                                  lastUsed: formatLastUsed(
                                                      connection.lastUsedAt,
                                                  ),
                                              })
                                            : t(
                                                  'Connected on {{connectedOn}} · Last active {{lastUsed}}',
                                                  {
                                                      connectedOn: formatDate(
                                                          connection.connectedAt,
                                                      ),
                                                      lastUsed: formatLastUsed(
                                                          connection.lastUsedAt,
                                                      ),
                                                  },
                                              )}
                                    </span>
                                </div>
                                {canManage && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        aria-label={t('Disconnect {{name}}', {
                                            name: connection.name,
                                        })}
                                        onClick={() => onDisconnect(connection)}
                                    >
                                        {t('Disconnect')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
