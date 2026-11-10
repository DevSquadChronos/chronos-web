import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import PageHeader from '@/components/page-header';
import {
    Tabs,
    TabsList,
    TabsTrigger,
    segmentTabsListClasses,
    segmentTabsTriggerClasses,
} from '@/components/ui/tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as editAppearance } from '@/routes/appearance';
import { dangerZone, edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

export default function SettingsLayout({
    children,
}: Readonly<PropsWithChildren>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const tabs = [
        {
            title: 'Profile',
            href: edit(),
        },
        {
            title: 'Security',
            href: editSecurity(),
        },
        {
            title: 'Appearance',
            href: editAppearance(),
        },
        {
            title: 'Danger zone',
            href: dangerZone(),
        },
    ];

    const activeTab = tabs.find((tab) => isCurrentOrParentUrl(tab.href))?.href
        .url;

    return (
        <div className="flex flex-col gap-4">
            <PageHeader
                title="Account settings"
                description="Manage your profile and account settings"
            />

            <Tabs value={activeTab ?? ''}>
                <TabsList
                    aria-label="Settings"
                    className={`${segmentTabsListClasses} max-w-full flex-wrap`}
                >
                    {tabs.map((tab) => (
                        <TabsTrigger
                            key={tab.title}
                            value={tab.href.url}
                            asChild
                            className={segmentTabsTriggerClasses}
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
