import { Clock } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type Props = {
    readonly seconds: number;
    readonly className?: string;
};

export default function TrackedTime({ seconds, className }: Props) {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-1 text-xs whitespace-nowrap text-muted-foreground tabular-nums',
                className,
            )}
            title={t('Time tracked in Chronos by all members')}
        >
            <Clock aria-hidden="true" className="size-3" />
            {format.duration(seconds, 'compact')}
        </span>
    );
}
