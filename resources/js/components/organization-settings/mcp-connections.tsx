import type { TFunction } from 'i18next';
import {
    Bot,
    MessageCircle,
    Plug,
    Sparkles,
    SquareTerminal,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useFormat } from '@/lib/format';
import { formatIntegrationDate, formatLastUsed } from '@/lib/integrations';

export type McpConnection = {
    readonly id: string;
    readonly name: string;
    readonly connectedAt: string | null;
    readonly lastUsedAt: string | null;
};

type Props = {
    readonly connections: readonly McpConnection[];
    readonly canManage: boolean;
    readonly onDisconnect: (connection: McpConnection) => void;
};

function assistantIcon(name: string): LucideIcon {
    const lowerName = name.toLowerCase();

    if (lowerName.includes('claude code') || lowerName.includes('cursor')) {
        return SquareTerminal;
    }

    if (lowerName.includes('claude')) {
        return Sparkles;
    }

    if (lowerName.includes('chatgpt') || lowerName.includes('openai')) {
        return MessageCircle;
    }

    return Bot;
}

function connectionMeta(
    connection: McpConnection,
    t: TFunction,
    locale: string,
): string {
    const since =
        connection.connectedAt === null
            ? null
            : t('Since {{date}}', {
                  date: formatIntegrationDate(connection.connectedAt, locale),
              });
    const active =
        connection.lastUsedAt === null
            ? t('not active yet')
            : t('active {{lastUsed}}', {
                  lastUsed: formatLastUsed(connection.lastUsedAt, locale),
              });

    return [since, active].filter((part) => part !== null).join(' · ');
}

export default function McpConnections({
    connections,
    canManage,
    onDisconnect,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <Card>
            <CardContent className="flex flex-col gap-4">
                <div className="flex flex-col gap-1">
                    <h4 className="font-semibold">
                        {t('AI assistant connections')}
                    </h4>
                    <p className="text-sm text-pretty text-muted-foreground">
                        {t(
                            'Assistants you connected by signing in to Chronos.',
                        )}
                    </p>
                </div>

                {connections.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-md border border-dashed px-4 py-6 text-center">
                        <Plug
                            className="size-5 text-muted-foreground"
                            aria-hidden
                        />
                        <p className="text-sm font-semibold">
                            {t('No assistants connected yet')}
                        </p>
                        <p className="text-sm text-pretty text-muted-foreground">
                            {t(
                                'They show up here once you sign in from one. You can disconnect any of them at any time.',
                            )}
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y">
                        {connections.map((connection) => {
                            const Icon = assistantIcon(connection.name);

                            return (
                                <li
                                    key={connection.id}
                                    className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                        <Icon className="size-4" aria-hidden />
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span className="truncate text-sm font-medium">
                                            {connection.name}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {connectionMeta(
                                                connection,
                                                t,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    {canManage && (
                                        <Button
                                            size="xs"
                                            variant="ghost"
                                            aria-label={t(
                                                'Disconnect {{name}}',
                                                {
                                                    name: connection.name,
                                                },
                                            )}
                                            onClick={() =>
                                                onDisconnect(connection)
                                            }
                                        >
                                            {t('Disconnect')}
                                        </Button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
