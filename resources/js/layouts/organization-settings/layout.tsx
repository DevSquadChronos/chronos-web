import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useTranslation } from 'react-i18next';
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
            title: t('General'),
            href: editGeneral(args),
            visible: can.organization.manageOrganization,
        },
        {
            title: t('Monitoring'),
            href: editMonitoring(args),
            visible: can.organization.updateMonitoring,
        },
        {
            title: t('Work hours'),
            href: editWorkHours(args),
            visible: can.organization.viewCompanyInsights,
        },
        {
            title: t('Integrations'),
            href: integrationsIndex(args),
            visible: true,
        },
        {
            title: t('Features'),
            href: editFeatures(args),
            visible: can.organization.manageFeatures,
        },
        {
            title: t('Target hours'),
            href: editTargetHours(args),
            visible: true,
        },
        {
            title: t('Danger zone'),
            href: dangerZone(args),
            visible: can.organization.deleteOrganization,
        },
    ].filter((tab) => tab.visible);

    const activeTab = tabs.find((tab) => isCurrentOrParentUrl(tab.href))?.href
        .url;

    return (
        <div className="flex flex-col gap-4">
            <PageHeader
                title={t('Settings')}
                description={
                    activeTab === editTargetHours(args).url
                        ? t('Your personal workday goals in this organization')
                        : t('How {{name}} behaves for everyone in it', {
                              name: currentOrganization.name,
                          })
                }
            />

            <Tabs value={activeTab ?? ''}>
                <TabsList
                    aria-label={t('Organization settings')}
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
