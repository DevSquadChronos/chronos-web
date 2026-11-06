import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { index as integrationsIndex } from '@/routes/integrations';
import { edit as editMonitoring } from '@/routes/monitoring';
import { dangerZone, edit as editGeneral } from '@/routes/organization';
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
            manageIntegrations: boolean;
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
            visible: can.organization.manageIntegrations,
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
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description={`How ${currentOrganization.name} behaves for everyone in it`}
            />

            <Tabs value={activeTab ?? ''} className="mb-6">
                <TabsList
                    aria-label="Organization settings"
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
