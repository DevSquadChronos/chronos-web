'use client';

import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';

import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';

export const NAV_TOOLTIP_CLASSES =
    'rounded-lg bg-electric px-2.5 py-2 text-[13px]/none font-bold text-oxford shadow-[0_0_0_1px_rgb(83_244_255/0.4),0_8px_24px_-6px_rgb(83_244_255/0.55)] [&>span>svg]:bg-electric [&>span>svg]:fill-electric';

export function NavMain({
    items,
    className,
}: Readonly<{
    items: {
        titleKey: string;
        url: string;
        activeUrl?: string;
        icon?: LucideIcon;
        badge?: number;
        textKey?: string;
        items?: {
            titleKey: string;
            url: string;
        }[];
    }[];
    className?: string;
}>) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTranslation();

    return (
        <SidebarGroup className={cn('px-3 py-0.5', className)}>
            <SidebarMenu className="gap-1.5">
                {items.map((item) => {
                    const isActive = isCurrentOrParentUrl(
                        item.activeUrl ?? item.url,
                    );

                    const title = t(item.titleKey);

                    return item.items?.length ? (
                        <Collapsible
                            key={item.titleKey}
                            asChild
                            defaultOpen={isActive}
                            className="group/collapsible"
                        >
                            <SidebarMenuItem>
                                <CollapsibleTrigger asChild>
                                    <SidebarMenuButton
                                        className="h-10"
                                        tooltip={title}
                                    >
                                        {item.icon && <item.icon />}
                                        <span>{title}</span>
                                        <ChevronRight className="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                    </SidebarMenuButton>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub>
                                        {item.items.map((subItem) => (
                                            <SidebarMenuSubItem
                                                key={subItem.titleKey}
                                            >
                                                <SidebarMenuSubButton
                                                    asChild
                                                    isActive={isCurrentOrParentUrl(
                                                        subItem.url,
                                                    )}
                                                >
                                                    <a href={subItem.url}>
                                                        <span>
                                                            {t(
                                                                subItem.titleKey,
                                                            )}
                                                        </span>
                                                    </a>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
                                        ))}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </SidebarMenuItem>
                        </Collapsible>
                    ) : (
                        <SidebarMenuItem key={item.titleKey}>
                            {isActive ? (
                                <span
                                    aria-hidden="true"
                                    className="absolute inset-y-2 -left-3 w-[3px] rounded-r-[3px] bg-electric shadow-[0_0_12px_1px_rgb(83_244_255/0.65)]"
                                />
                            ) : null}
                            <SidebarMenuButton
                                asChild
                                variant="nav"
                                className="h-10"
                                tooltip={{
                                    children: title,
                                    className: NAV_TOOLTIP_CLASSES,
                                }}
                                isActive={isActive}
                            >
                                <Link href={item.url}>
                                    {item.icon && <item.icon />}
                                    <span>{title}</span>
                                    {item.badge && item.textKey ? (
                                        <span className="sr-only">{`, ${item.badge} ${t(item.textKey)}`}</span>
                                    ) : null}
                                </Link>
                            </SidebarMenuButton>
                            {item.badge ? (
                                <SidebarMenuBadge
                                    aria-hidden="true"
                                    className="right-2.5 rounded-full bg-white/20 px-1.5 font-semibold text-white peer-data-[size=default]/menu-button:top-2.5"
                                >
                                    {item.badge > 99 ? '99+' : item.badge}
                                </SidebarMenuBadge>
                            ) : null}
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
