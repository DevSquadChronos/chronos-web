import { ChevronDownIcon, ChevronUpIcon, ChevronsUpDownIcon } from 'lucide-react';
import * as React from 'react';

import { cn } from '@/lib/utils';

export type SortDir = 'asc' | 'desc';
export type SortState = { key: string; dir: SortDir };

type HeaderCellProps = React.ComponentProps<'th'> & {
    sortKey?: string;
    currentSort?: SortState;
    onSort?: (key: string) => void;
};

type TableComponent = React.FC<React.ComponentProps<'table'>> & {
    Head: React.FC<React.ComponentProps<'thead'>>;
    Body: React.FC<React.ComponentProps<'tbody'>>;
    Row: React.FC<React.ComponentProps<'tr'>>;
    HeaderCell: React.FC<HeaderCellProps>;
    Cell: React.FC<React.ComponentProps<'td'>>;
};

function TableRoot({ className, ...props }: Readonly<React.ComponentProps<'table'>>) {
    return (
        <div className="overflow-x-auto rounded-xl shadow-lg border border-base-300">
            <table className={cn('table w-full', className)} {...props} />
        </div>
    );
}

function TableHead({ className, ...props }: Readonly<React.ComponentProps<'thead'>>) {
    return <thead className={cn(className)} {...props} />;
}

function TableBody({ className, ...props }: Readonly<React.ComponentProps<'tbody'>>) {
    return <tbody className={cn(className)} {...props} />;
}

function TableRow({ className, ...props }: Readonly<React.ComponentProps<'tr'>>) {
    return (
        <tr
            className={cn(
                'bg-base-100 hover:bg-base-200 transition-colors duration-150 border-b border-base-300 last:border-0',
                className,
            )}
            {...props}
        />
    );
}

function TableHeaderCell({ className, children, sortKey, currentSort, onSort, ...props }: Readonly<HeaderCellProps>) {
    const isSorted = !!sortKey && currentSort?.key === sortKey;
    const sortable = !!sortKey && !!onSort;

    let Icon = ChevronsUpDownIcon;
    if (currentSort && currentSort.key === sortKey) {
        Icon = currentSort.dir === 'asc' ? ChevronUpIcon : ChevronDownIcon;
    }

    return (
        <th
            className={cn(
                'py-2.5 px-3 text-left text-xs bg-base-200 uppercase tracking-widest whitespace-nowrap',
                sortable && 'cursor-pointer select-none hover:bg-base-300',
                className,
            )}
            onClick={sortKey && onSort ? () => onSort(sortKey) : undefined}
            {...props}
        >
            <span className="flex items-center gap-1">
                {children}
                {sortable && (
                    <Icon className={cn('size-3.5', isSorted ? 'text-base-content/60' : 'text-base-content/30')} />
                )}
            </span>
        </th>
    );
}

function TableCell({ className, ...props }: Readonly<React.ComponentProps<'td'>>) {
    return (
        <td
            className={cn(
                'text-sm text-base-content font-medium p-3 leading-5',
                className,
            )}
            {...props}
        />
    );
}

const Table = TableRoot as TableComponent;
Table.Head = TableHead;
Table.Body = TableBody;
Table.Row = TableRow;
Table.HeaderCell = TableHeaderCell;
Table.Cell = TableCell;

export { Table };
