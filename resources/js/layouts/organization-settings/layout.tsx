import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { dangerZone, edit as editGeneral } from '@/routes/organization';
import type { Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: {
        organization: {
            manageOrganization: boolean;
            deleteOrganization: boolean;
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
            title: 'Danger zone',
            href: dangerZone(args),
            visible: can.organization.deleteOrganization,
        },
    ].filter((tab) => tab.visible);

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description={`How ${currentOrganization.name} behaves for everyone in it`}
            />

            <nav
                className="mb-6 inline-flex flex-wrap gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
                aria-label="Organization settings"
            >
                {tabs.map((tab) => {
                    const active = isCurrentOrParentUrl(tab.href);

                    return (
                        <Link
                            key={tab.title}
                            href={tab.href}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'rounded-md px-3.5 py-1.5 text-sm transition-colors',
                                active
                                    ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                                    : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                            )}
                        >
                            {tab.title}
                        </Link>
                    );
                })}
            </nav>

            <div className="max-w-3xl space-y-6">{children}</div>
        </div>
    );
}
