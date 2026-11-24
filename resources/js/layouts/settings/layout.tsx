import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editLanguage } from '@/routes/language';
import { dangerZone, edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

export default function SettingsLayout({
    children,
}: Readonly<PropsWithChildren>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTranslation();

    const tabs = [
        {
            title: t('layout.accountSettings.tabs.profile'),
            href: edit(),
        },
        {
            title: t('layout.accountSettings.tabs.security'),
            href: editSecurity(),
        },
        {
            title: t('layout.accountSettings.tabs.appearance'),
            href: editAppearance(),
        },
        {
            title: t('settings.language.tab'),
            href: editLanguage(),
        },
        {
            title: t('layout.accountSettings.tabs.dangerZone'),
            href: dangerZone(),
        },
    ];

    const activeTab = tabs.find((tab) => isCurrentOrParentUrl(tab.href))?.href
        .url;

    return (
        <div className="flex flex-col gap-4">
            <PageHeader
                title={t('layout.accountSettings.title')}
                description={t('layout.accountSettings.description')}
            />

            <Tabs value={activeTab ?? ''}>
                <TabsList
                    aria-label={t('layout.accountSettings.tabsLabel')}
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
