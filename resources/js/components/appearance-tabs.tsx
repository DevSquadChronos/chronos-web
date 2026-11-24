import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { useTranslation } from 'react-i18next';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

const activeTabClasses: Record<Appearance, string> = {
    light: '[html[data-appearance=light]_&]:bg-white [html[data-appearance=light]_&]:text-foreground [html[data-appearance=light]_&]:shadow-xs dark:[html[data-appearance=light]_&]:bg-slate-700 dark:[html[data-appearance=light]_&]:text-slate-100',
    dark: '[html[data-appearance=dark]_&]:bg-white [html[data-appearance=dark]_&]:text-foreground [html[data-appearance=dark]_&]:shadow-xs dark:[html[data-appearance=dark]_&]:bg-slate-700 dark:[html[data-appearance=dark]_&]:text-slate-100',
    system: '[html[data-appearance=system]_&]:bg-white [html[data-appearance=system]_&]:text-foreground [html[data-appearance=system]_&]:shadow-xs dark:[html[data-appearance=system]_&]:bg-slate-700 dark:[html[data-appearance=system]_&]:text-slate-100',
};

export default function AppearanceToggleTab({
    className = '',
    ...props
}: Readonly<HTMLAttributes<HTMLDivElement>>) {
    const { updateAppearance } = useAppearance();
    const { t } = useTranslation();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: t('layout.appearance.light') },
        { value: 'dark', icon: Moon, label: t('layout.appearance.dark') },
        {
            value: 'system',
            icon: Monitor,
            label: t('layout.appearance.system'),
        },
    ];

    return (
        <div
            className={cn(
                'inline-flex gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'flex items-center rounded-md px-3.5 py-1.5 text-slate-500 transition-colors hover:bg-slate-200/60 hover:text-black dark:text-slate-400 dark:hover:bg-slate-700/60',
                        activeTabClasses[value],
                    )}
                >
                    <Icon className="-ml-1 h-4 w-4" />
                    <span className="ml-1.5 text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}
