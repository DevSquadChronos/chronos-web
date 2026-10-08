import * as React from 'react';

import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const PAGINATION_STEP_CLASSES = cn(
    buttonVariants({ variant: 'outline-neutral', size: 'sm' }),
    'h-8 rounded-[8px] py-0',
);

function paginationLinkClassName(isActive?: boolean): string {
    return cn(
        'flex size-10 shrink-0 items-center justify-center rounded-[8px] text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-700 dark:focus-visible:ring-indigo-400',
        isActive &&
            'border border-indigo-200 bg-indigo-100 text-indigo-700 hover:bg-indigo-100 dark:border-transparent dark:bg-muted-foreground/25 dark:text-foreground dark:hover:bg-muted-foreground/25',
    );
}

function Pagination({ className, ...props }: React.ComponentProps<'nav'>) {
    return (
        <nav
            role="navigation"
            aria-label="pagination"
            data-slot="pagination"
            className={cn('mx-auto flex w-full justify-center', className)}
            {...props}
        />
    );
}

function PaginationContent({
    className,
    ...props
}: React.ComponentProps<'ul'>) {
    return (
        <ul
            data-slot="pagination-content"
            className={cn('flex flex-row items-center gap-0.5', className)}
            {...props}
        />
    );
}

function PaginationItem({ ...props }: React.ComponentProps<'li'>) {
    return <li data-slot="pagination-item" {...props} />;
}

type PaginationLinkProps = {
    isActive?: boolean;
} & React.ComponentProps<'a'>;

function PaginationLink({
    className,
    isActive,
    ...props
}: PaginationLinkProps) {
    return (
        <a
            aria-current={isActive ? 'page' : undefined}
            data-slot="pagination-link"
            data-active={isActive}
            className={cn(paginationLinkClassName(isActive), className)}
            {...props}
        />
    );
}

function PaginationPrevious({
    className,
    ...props
}: React.ComponentProps<'a'>) {
    return (
        <a
            data-slot="pagination-previous"
            aria-label="Go to previous page"
            className={cn(PAGINATION_STEP_CLASSES, className)}
            {...props}
        >
            Previous
        </a>
    );
}

function PaginationNext({
    className,
    ...props
}: React.ComponentProps<'a'>) {
    return (
        <a
            data-slot="pagination-next"
            aria-label="Go to next page"
            className={cn(PAGINATION_STEP_CLASSES, className)}
            {...props}
        >
            Next
        </a>
    );
}

function PaginationEllipsis({
    className,
    ...props
}: React.ComponentProps<'span'>) {
    return (
        <span
            aria-hidden
            data-slot="pagination-ellipsis"
            className={cn(
                'flex size-10 shrink-0 items-center justify-center text-sm font-medium text-slate-700 dark:text-slate-300',
                className,
            )}
            {...props}
        >
            …<span className="sr-only">More pages</span>
        </span>
    );
}

export {
    PAGINATION_STEP_CLASSES,
    paginationLinkClassName,
    Pagination,
    PaginationContent,
    PaginationLink,
    PaginationItem,
    PaginationPrevious,
    PaginationNext,
    PaginationEllipsis,
};
