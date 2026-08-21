import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { TableHead } from '@/components/ui/table';
import type { SortDirection } from '@/lib/query-string';

export default function SortableDateHeader({
    direction,
    onToggle,
    label = 'Date',
}: {
    readonly direction: SortDirection;
    readonly onToggle: () => void;
    readonly label?: string;
}) {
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
                className="inline-flex items-center gap-1.5 hover:text-foreground"
            >
                {label}
                <Icon
                    className={
                        direction
                            ? 'size-3.5'
                            : 'size-3.5 text-muted-foreground/50'
                    }
                />
            </button>
        </TableHead>
    );
}
