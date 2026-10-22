import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { jira } from '@/lib/integrations';
import { index as integrationsIndex } from '@/routes/integrations';
import type { Organization } from '@/types';

type Props = {
    readonly jiraConnected: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function JiraIntegration({ jiraConnected }: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (!currentOrganization) {
        return null;
    }

    const Icon = jira.icon;

    return (
        <>
            <Head title={jira.name} />

            <div className="flex flex-col gap-4">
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
                                {jira.name}
                            </span>
                        </li>
                    </ol>
                </nav>

                <Card>
                    <CardContent className="flex flex-wrap items-center gap-4">
                        <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                            <Icon className="size-5" aria-hidden />
                        </div>

                        <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-1">
                            <div className="flex items-center gap-2">
                                <h1 className="font-semibold">{jira.name}</h1>
                                {jiraConnected ? (
                                    <Badge variant="green">Connected</Badge>
                                ) : (
                                    <Badge variant="neutral">
                                        Not connected
                                    </Badge>
                                )}
                            </div>
                            <p className="text-sm text-pretty text-muted-foreground">
                                {jira.description}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
