import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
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
            viewCompanyInsights: boolean;
        };
    };
};

export default function OrganizationSettingsLayout({
    children,
}: Readonly<PropsWithChildren>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTranslation();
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
            title: t('layout.organizationSettings.tabs.general'),
            href: editGeneral(args),
            visible: can.organization.manageOrganization,
        },
        {
            title: t('layout.organizationSettings.tabs.monitoring'),
            href: editMonitoring(args),
            visible: can.organization.updateMonitoring,
        },
        {
            title: t('layout.organizationSettings.tabs.workHours'),
            href: editWorkHours(args),
            visible: can.organization.viewCompanyInsights,
        },
        {
            title: t('layout.organizationSettings.tabs.integrations'),
            href: integrationsIndex(args),
            visible: true,
        },
        {
            title: t('layout.organizationSettings.tabs.dangerZone'),
            href: dangerZone(args),
            visible: can.organization.deleteOrganization,
        },
    ].filter((tab) => tab.visible);

    const activeTab = tabs.find((tab) => isCurrentOrParentUrl(tab.href))?.href
        .url;

    return (
        <div className="flex flex-col gap-4">
            <PageHeader
                title={t('layout.organizationSettings.title')}
                description={t('layout.organizationSettings.description', {
                    name: currentOrganization.name,
                })}
            />

            <Tabs value={activeTab ?? ''}>
                <TabsList
                    aria-label={t('layout.organizationSettings.tabsLabel')}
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
