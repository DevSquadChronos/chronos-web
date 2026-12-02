import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import PageHeader from '@/components/page-header';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as editFeatures } from '@/routes/features';
import { index as integrationsIndex } from '@/routes/integrations';
import { edit as editMonitoring } from '@/routes/monitoring';
import { dangerZone, edit as editGeneral } from '@/routes/organization';
import { edit as editTargetHours } from '@/routes/targetHours';
import { edit as editWorkHours } from '@/routes/workHours';
import type { Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: {
        organization: {
            manageOrganization: boolean;
            deleteOrganization: boolean;
            updateMonitoring: boolean;
            manageFeatures: boolean;
            viewCompanyInsights: boolean;
        };
    };
};

export default function OrganizationSettingsLayout({
    children,
}: Readonly<PropsWithChildren>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (!currentOrganization) {
        return null;
    }

    const args = { organization: currentOrganization.slug };

    const tabs = [
        {
            title: 'General',
            href: editGeneral(args),
            visible: can.organization.manageOrganization,
        },
        {
            title: 'Monitoring',
            href: editMonitoring(args),
            visible: can.organization.updateMonitoring,
        },
        {
            title: 'Work hours',
            href: editWorkHours(args),
            visible: can.organization.viewCompanyInsights,
        },
        {
            title: 'Integrations',
            href: integrationsIndex(args),
            visible: true,
        },
        {
            title: 'Features',
            href: editFeatures(args),
            visible: can.organization.manageFeatures,
        },
        {
            title: 'Target hours',
            href: editTargetHours(args),
            visible: true,
        },
        {
            title: 'Danger zone',
            href: dangerZone(args),
            visible: can.organization.deleteOrganization,
        },
    ].filter((tab) => tab.visible);

    const activeTab = tabs.find((tab) => isCurrentOrParentUrl(tab.href))?.href
        .url;

    return (
        <div className="flex flex-col gap-4">
            <PageHeader
                title="Settings"
                description={
                    activeTab === editTargetHours(args).url
                        ? 'Your personal workday goals in this organization'
                        : `How ${currentOrganization.name} behaves for everyone in it`
                }
            />

            <Tabs value={activeTab ?? ''}>
                <TabsList
                    aria-label="Organization settings"
                    variant="segment"
                    className="max-w-full flex-wrap"
                >
                    {tabs.map((tab) => (
                        <TabsTrigger
                            key={tab.title}
                            value={tab.href.url}
                            asChild
                        >
                            <Link href={tab.href}>{tab.title}</Link>
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>

            <div className="space-y-6">{children}</div>
        </div>
    );
}
