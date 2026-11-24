import { Hourglass } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

type Props = {
    readonly compact?: boolean;
    readonly className?: string;
};

export default function NotAvailableYet({ compact = false, className }: Props) {
    const { t } = useTranslation();

    if (compact) {
        return (
            <span
                className={cn(
                    'inline-flex items-center gap-1 rounded-full border border-dashed border-border px-2 py-0.5 text-[11px]/4 font-semibold tracking-[0.04em] text-muted-foreground uppercase',
                    className,
                )}
            >
                <Hourglass className="size-3" aria-hidden="true" />
                {t('dashboard.notAvailable.title')}
            </span>
        );
    }

    return (
        <div
            className={cn(
                'flex flex-1 flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-border bg-muted/40 px-4 py-6 text-center',
                className,
            )}
        >
            <Hourglass
                className="size-5 text-muted-foreground"
                aria-hidden="true"
            />
            <p className="text-sm font-semibold text-foreground">
                {t('dashboard.notAvailable.title')}
            </p>
            <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                {t('dashboard.notAvailable.body')}
            </p>
        </div>
    );
}
