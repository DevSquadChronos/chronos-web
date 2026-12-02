import { Head, Link, usePage } from '@inertiajs/react';
import { Building2, ChevronRight, Eye } from 'lucide-react';
import McpSetupSteps, {
    McpCopyValue,
} from '@/components/organization-settings/mcp-setup-steps';
import { Card, CardContent } from '@/components/ui/card';
import { aiAssistants } from '@/lib/integrations';
import { index as integrationsIndex } from '@/routes/integrations';
import type { Organization } from '@/types';

export type McpToken = {
    readonly createdAt: string | null;
    readonly lastUsedAt: string | null;
    readonly expiresAt: string | null;
};

export type McpConnectionProps = {
    readonly id: string;
    readonly name: string;
    readonly connectedAt: string | null;
    readonly lastUsedAt: string | null;
};

export type Mcp = {
    readonly url: string;
    readonly canManage: boolean;
    readonly token: McpToken | null;
    readonly connections: readonly McpConnectionProps[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function McpIntegration({ mcp }: { readonly mcp: Mcp }) {
    const { organizations, currentOrganizationId, auth } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (currentOrganization === undefined) {
        return null;
    }

    return (
        <>
            <Head title={aiAssistants.name} />

            <div className="flex flex-col gap-6">
                <nav aria-label="Breadcrumb">
                    <ol className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <li>
                            <Link
                                href={integrationsIndex({
                                    organization: currentOrganization.slug,
                                })}
                                className="hover:text-foreground"
                            >
                                Integrations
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
                                {aiAssistants.name}
                            </span>
                        </li>
                    </ol>
                </nav>

                <div className="flex flex-col gap-1">
                    <h2 className="text-xl font-extrabold tracking-tight">
                        {aiAssistants.name}
                    </h2>
                    <p className="text-sm text-pretty text-muted-foreground">
                        Ask Claude, ChatGPT, Cursor or another MCP client about
                        your time in Chronos.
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
                                You’re viewing as {auth.user.name}
                            </p>
                            <p>
                                Only {auth.user.name} can create tokens or
                                disconnect assistants.
                            </p>
                        </div>
                    </div>
                )}

                <Card>
                    <CardContent className="flex flex-col gap-2">
                        <p className="text-sm font-semibold">Server URL</p>
                        <McpCopyValue
                            value={{
                                kind: 'line',
                                value: mcp.url,
                                what: 'URL',
                            }}
                        />
                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Building2 className="size-3.5" aria-hidden />
                            Works only in {currentOrganization.name}. Each
                            organization has its own URL.
                        </p>
                    </CardContent>
                </Card>

                <section className="flex flex-col gap-3">
                    <div className="flex flex-col gap-0.5">
                        <h3 className="text-lg font-extrabold tracking-tight">
                            Connect your assistant
                        </h3>
                        <p className="text-sm text-pretty text-muted-foreground">
                            Pick your assistant and follow the steps. Most
                            connect by signing in to Chronos. Takes about a
                            minute.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 items-start gap-4 @min-[1024px]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <Card>
                            <CardContent>
                                <McpSetupSteps
                                    url={mcp.url}
                                    hasToken={mcp.token !== null}
                                />
                            </CardContent>
                        </Card>
                    </div>
                </section>
            </div>
        </>
    );
}
