import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { TableHead } from '@/components/ui/table';
import type { SortDirection } from '@/lib/query-string';

export default function SortableDateHeader({
    direction,
    onToggle,
    label,
}: {
    readonly direction: SortDirection;
    readonly onToggle: () => void;
    readonly label?: string;
}) {
    const { t } = useTranslation();
    const Icon =
        direction === 'asc'
            ? ArrowUp
            : direction === 'desc'
              ? ArrowDown
              : ArrowUpDown;

    return (
        <TableHead>
            <button
                type="button"
                onClick={onToggle}
                className="inline-flex items-center gap-1.5 text-white hover:text-white/80"
            >
                {label ?? t('ui.date')}
                <Icon
                    className={
                        direction ? 'size-3.5' : 'size-3.5 text-white/50'
                    }
                />
            </button>
        </TableHead>
    );
}
