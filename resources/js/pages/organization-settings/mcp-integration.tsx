import { Head, Link, router, usePage } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import {
    Building2,
    ChevronRight,
    Eye,
    KeyRound,
    RefreshCw,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import DisconnectMcpConnectionDialog from '@/components/organization-settings/disconnect-mcp-connection-dialog';
import McpConnections from '@/components/organization-settings/mcp-connections';
import type { McpConnection } from '@/components/organization-settings/mcp-connections';
import {
    McpHowItWorks,
    McpReference,
} from '@/components/organization-settings/mcp-guide';
import McpSetupSteps, {
    McpCopyValue,
} from '@/components/organization-settings/mcp-setup-steps';
import McpTokenDialog from '@/components/organization-settings/mcp-token-dialog';
import NewMcpTokenDialog from '@/components/organization-settings/new-mcp-token-dialog';
import RevokeMcpTokenDialog from '@/components/organization-settings/revoke-mcp-token-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/lib/format';
import {
    aiAssistants,
    formatIntegrationDate,
    formatLastUsed,
} from '@/lib/integrations';
import { index as integrationsIndex } from '@/routes/integrations';
import { store as storeMcpToken } from '@/routes/integrations/mcp';
import type { Organization } from '@/types';

export type McpToken = {
    readonly createdAt: string | null;
    readonly lastUsedAt: string | null;
    readonly expiresAt: string | null;
};

export type Mcp = {
    readonly url: string;
    readonly canManage: boolean;
    readonly connected: boolean;
    readonly connectedBySignIn: boolean;
    readonly tokenLifetimeDays: number;
    readonly token: McpToken | null;
    readonly connections: readonly McpConnection[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function tokenMeta(token: McpToken, t: TFunction, locale: string): string {
    const created =
        token.createdAt === null
            ? null
            : t('Created on {{date}}', {
                  date: formatIntegrationDate(token.createdAt, locale),
              });
    const lastUsed =
        token.lastUsedAt === null
            ? t('never used')
            : t('last used {{time}}', {
                  time: formatLastUsed(token.lastUsedAt, locale),
              });
    const expires =
        token.expiresAt === null
            ? null
            : t('expires on {{date}}', {
                  date: formatIntegrationDate(token.expiresAt, locale),
              });

    return [created, lastUsed, expires]
        .filter((part) => part !== null)
        .join(' · ');
}

function PersonalTokenCard({
    mcp,
    organization,
}: {
    readonly mcp: Mcp;
    readonly organization: Organization;
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { flash } = usePage();
    const [dismissedToken, setDismissedToken] = useState<string | null>(null);
    const [newTokenOpen, setNewTokenOpen] = useState(false);
    const [revokeOpen, setRevokeOpen] = useState(false);
    const [creating, setCreating] = useState(false);
    const flashedToken =
        typeof flash.mcpToken === 'string' ? flash.mcpToken : null;
    const shownToken = flashedToken === dismissedToken ? null : flashedToken;

    const createToken = () =>
        router.visit(storeMcpToken({ organization: organization.slug }), {
            preserveScroll: true,
            onStart: () => setCreating(true),
            onFinish: () => setCreating(false),
            onSuccess: () => setNewTokenOpen(false),
        });

    return (
        <Card>
            <CardContent className="flex flex-col gap-3">
                <div className="flex flex-col gap-1">
                    <h4 className="font-semibold">{t('Personal token')}</h4>
                    <p className="text-sm text-pretty text-muted-foreground">
                        {t(
                            'For tools that can’t sign in. Only for you, only for {{organization}}, for {{days}} days.',
                            {
                                organization: organization.name,
                                days: mcp.tokenLifetimeDays,
                            },
                        )}
                    </p>
                </div>

                {mcp.token === null ? (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            {t('No token.')}
                        </p>
                        {mcp.canManage && (
                            <Button
                                size="sm"
                                disabled={creating}
                                onClick={createToken}
                            >
                                {creating ? <Spinner /> : <KeyRound />}
                                {t('Create token')}
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <p className="text-xs text-muted-foreground">
                            {tokenMeta(mcp.token, t, locale)}
                        </p>
                        {mcp.canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    size="sm"
                                    variant="outline-neutral"
                                    disabled={creating}
                                    onClick={() => setNewTokenOpen(true)}
                                >
                                    <RefreshCw />
                                    {t('New token')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={creating}
                                    onClick={() => setRevokeOpen(true)}
                                >
                                    {t('Revoke')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </CardContent>

            <McpTokenDialog
                token={shownToken}
                onClose={() => setDismissedToken(shownToken)}
            />
            <NewMcpTokenDialog
                open={newTokenOpen}
                onOpenChange={setNewTokenOpen}
                processing={creating}
                onConfirm={createToken}
            />
            <RevokeMcpTokenDialog
                open={revokeOpen}
                onOpenChange={setRevokeOpen}
                organization={organization}
            />
        </Card>
    );
}

export default function McpIntegration({ mcp }: { readonly mcp: Mcp }) {
    const { t } = useTranslation();
    const { organizations, currentOrganizationId, auth } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [disconnecting, setDisconnecting] = useState<McpConnection | null>(
        null,
    );

    if (currentOrganization === undefined) {
        return null;
    }

    return (
        <>
            <Head title={t(aiAssistants.nameKey)} />

            <div className="flex flex-col gap-6">
                <nav aria-label={t('Breadcrumb')}>
                    <ol className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <li>
                            <Link
                                href={integrationsIndex({
                                    organization: currentOrganization.slug,
                                })}
                                className="hover:text-foreground"
                            >
                                {t('Integrations')}
                            </Link>
                        </li>
                        <li aria-hidden>
                            <ChevronRight className="size-4" />
                        </li>
                        <li>
                            <span
                                aria-current="page"
                                className="text-foreground"
                            >
                                {t(aiAssistants.nameKey)}
                            </span>
                        </li>
                    </ol>
                </nav>

                <div className="flex flex-col gap-1">
                    <h2 className="text-xl font-extrabold tracking-tight">
                        {t(aiAssistants.nameKey)}
                    </h2>
                    <p className="text-sm text-pretty text-muted-foreground">
                        {t(
                            'Ask Claude, ChatGPT, Cursor or another MCP client about your time in Chronos, or have it start your timer.',
                        )}
                    </p>
                </div>

                {!mcp.canManage && (
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100"
                    >
                        <Eye className="mt-0.5 size-4 shrink-0" aria-hidden />
                        <div className="flex flex-col gap-0.5">
                            <p className="font-semibold">
                                {t('You’re viewing as {{name}}', {
                                    name: auth.user.name,
                                })}
                            </p>
                            <p>
                                {t(
                                    'Only {{name}} can create tokens or disconnect assistants.',
                                    { name: auth.user.name },
                                )}
                            </p>
                        </div>
                    </div>
                )}

                <Card>
                    <CardContent className="flex flex-col gap-2">
                        <p className="text-sm font-semibold">
                            {t('Server URL')}
                        </p>
                        <McpCopyValue
                            value={{
                                kind: 'line',
                                value: mcp.url,
                                what: 'URL',
                            }}
                        />
                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Building2 className="size-3.5" aria-hidden />
                            {t(
                                'Works only in {{organization}}. Each organization has its own URL.',
                                { organization: currentOrganization.name },
                            )}
                        </p>
                    </CardContent>
                </Card>

                <McpHowItWorks
                    connected={mcp.connectedBySignIn}
                    organizationName={currentOrganization.name}
                />

                <section className="flex flex-col gap-3">
                    <div className="flex flex-col gap-0.5">
                        <h3 className="text-lg font-extrabold tracking-tight">
                            {t('Connect your assistant')}
                        </h3>
                        <p className="text-sm text-pretty text-muted-foreground">
                            {t(
                                'Pick your assistant and follow the steps. Most connect by signing in to Chronos. Takes about a minute.',
                            )}
                        </p>
                    </div>

                    <div className="grid grid-cols-1 items-start gap-4 @min-[1024px]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <Card>
                            <CardContent>
                                <McpSetupSteps
                                    url={mcp.url}
                                    organizationSlug={currentOrganization.slug}
                                    hasToken={mcp.token !== null}
                                />
                            </CardContent>
                        </Card>

                        <div className="flex flex-col gap-4">
                            <McpConnections
                                connections={mcp.connections}
                                canManage={mcp.canManage}
                                onDisconnect={setDisconnecting}
                            />
                            <PersonalTokenCard
                                mcp={mcp}
                                organization={currentOrganization}
                            />
                        </div>
                    </div>
                </section>

                <McpReference tokenLifetimeDays={mcp.tokenLifetimeDays} />
            </div>

            <DisconnectMcpConnectionDialog
                connection={disconnecting}
                onClose={() => setDisconnecting(null)}
                organization={currentOrganization}
            />
        </>
    );
}
