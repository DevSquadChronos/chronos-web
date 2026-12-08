import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { Appearance } from '@/hooks/use-appearance';
import { nextAppearance, useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

const options: readonly {
    readonly value: Appearance;
    readonly labelKey: string;
    readonly icon: LucideIcon;
    readonly activeSegment: string;
    readonly activeIcon: string;
}[] = [
    {
        value: 'light',
        labelKey: 'Light',
        icon: Sun,
        activeSegment:
            '[html[data-appearance=light]_&]:bg-sidebar-selected [html[data-appearance=light]_&]:text-sidebar-accent-foreground',
        activeIcon: '[html[data-appearance=light]_&]:block',
    },
    {
        value: 'dark',
        labelKey: 'Dark',
        icon: Moon,
        activeSegment:
            '[html[data-appearance=dark]_&]:bg-sidebar-selected [html[data-appearance=dark]_&]:text-sidebar-accent-foreground',
        activeIcon: '[html[data-appearance=dark]_&]:block',
    },
    {
        value: 'system',
        labelKey: 'System',
        icon: Monitor,
        activeSegment:
            '[html[data-appearance=system]_&]:bg-sidebar-selected [html[data-appearance=system]_&]:text-sidebar-accent-foreground',
        activeIcon: '[html[data-appearance=system]_&]:block',
    },
];

export function ThemeSwitch() {
    const { appearance, resolvedAppearance, updateAppearance } =
        useAppearance();
    const { state, isMobile } = useSidebar();
    const { t } = useTranslation();
    const isCollapsed = state === 'collapsed' && !isMobile;

    const resolvedLabel =
        resolvedAppearance === 'dark' ? t('Dark') : t('Light');

    const labelFor = (value: Appearance): string => {
        const option = options.find((candidate) => candidate.value === value);
        const label = option ? t(option.labelKey) : value;

        return value === 'system'
            ? t('{{label}} ({{resolved}})', {
                  label,
                  resolved: resolvedLabel,
              })
            : label;
    };

    if (isCollapsed) {
        const tooltip = t('Theme: {{label}}', {
            label: labelFor(appearance),
        });
        const next = nextAppearance(appearance);

        return (
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        variant="nav"
                        className="h-10 text-sidebar-muted"
                        tooltip={tooltip}
                        aria-label={t('{{current}}. Change to {{next}}', {
                            current: tooltip,
                            next: labelFor(next),
                        })}
                        onClick={() => updateAppearance(next)}
                    >
                        {options.map(({ value, icon: Icon, activeIcon }) => (
                            <Icon
                                key={value}
                                aria-hidden="true"
                                className={cn('hidden', activeIcon)}
                            />
                        ))}
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <div className="flex h-10 items-center justify-between gap-2 pr-1 pl-2.5">
                    <span className="text-sm font-medium text-sidebar-muted">
                        {t('Theme')}
                    </span>
                    <div
                        role="group"
                        aria-label={t('Theme')}
                        className="flex gap-0.5 rounded-xl bg-sidebar-accent p-0.5"
                    >
                        {options.map(({ value, icon: Icon, activeSegment }) => (
                            <button
                                key={value}
                                type="button"
                                title={labelFor(value)}
                                aria-label={labelFor(value)}
                                aria-pressed={appearance === value}
                                onClick={() => updateAppearance(value)}
                                className={cn(
                                    'grid h-[30px] w-[34px] place-items-center rounded-[10px] text-sidebar-icon outline-hidden transition-colors hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring',
                                    activeSegment,
                                )}
                            >
                                <Icon className="size-4" />
                            </button>
                        ))}
                    </div>
                </div>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
