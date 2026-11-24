import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent } from '@/components/ui/card';
import type { Integration } from '@/lib/integrations';

type Props = {
    readonly integration: Integration;
    readonly connected: boolean;
    readonly account?: string;
    readonly action?: ReactNode;
    readonly meta?: ReactNode;
};

export default function IntegrationCard({
    integration,
    connected,
    account,
    action,
    meta,
}: Props) {
    const { t } = useTranslation();
    const Icon = integration.icon;

    return (
        <Card className="h-full">
            <CardContent className="flex h-full min-h-42 flex-col gap-6">
                <Icon className="size-5 text-foreground" aria-hidden />

                <div className="flex flex-1 flex-col gap-1.5">
                    <h2 className="font-semibold">{t(integration.nameKey)}</h2>
                    <p className="text-sm text-pretty text-muted-foreground">
                        {t(integration.descriptionKey)}
                    </p>
                    {meta && (
                        <p className="text-xs text-muted-foreground">{meta}</p>
                    )}
                </div>

                <div className="flex min-h-8 items-center justify-between gap-2 text-sm text-muted-foreground">
                    {connected ? (
                        <span className="flex min-w-0 items-center gap-1.5">
                            <span className="size-1.5 shrink-0 rounded-full bg-emerald-400" />
                            <span className="shrink-0">
                                {t('misc.connected')}
                            </span>
                            {account && (
                                <span className="truncate text-muted-foreground">
                                    · {account}
                                </span>
                            )}
                        </span>
                    ) : (
                        <span>
                            {integration.comingSoon && t('misc.comingSoon')}
                        </span>
                    )}
                    {action}
                </div>
            </CardContent>
        </Card>
    );
}
