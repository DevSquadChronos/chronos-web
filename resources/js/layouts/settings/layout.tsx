import { Link, usePage } from '@inertiajs/react';
import { Building2, Lock, Shield, SunMoon, User } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editOrganization } from '@/routes/organization';
import { edit } from '@/routes/profile';
import { index as rolesIndex } from '@/routes/roles';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem, Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: { manageRoles: boolean };
};

export default function SettingsLayout({
    children,
}: Readonly<PropsWithChildren>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const sidebarNavItems: NavItem[] = [
        {
            title: 'Profile',
            href: edit(),
            icon: User,
        },
        ...(currentOrganization
            ? [
                  {
                      title: 'Organization',
                      href: editOrganization({
                          organization: currentOrganization.slug,
                      }),
                      icon: Building2,
                  },
              ]
            : []),
        ...(currentOrganization && can.manageRoles
            ? [
                  {
                      title: 'Roles',
                      href: rolesIndex({
                          organization: currentOrganization.slug,
                      }),
                      icon: Lock,
                  },
              ]
            : []),
        {
            title: 'Security',
            href: editSecurity(),
            icon: Shield,
        },
        {
            title: 'Appearance',
            href: editAppearance(),
            icon: SunMoon,
        },
    ];

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Settings"
                    >
                        {sidebarNavItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                variant="ghost"
                                size="sm"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-accent': isCurrentOrParentUrl(
                                        item.href,
                                    ),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
