import * as React from 'react';

import { cn } from '@/lib/utils';

const PAGINATION_STEP_CLASSES =
    'inline-flex h-[30px] shrink-0 items-center justify-center gap-1.5 rounded-full border border-divider bg-secondary px-2.5 text-[13px]/[18px] font-semibold text-body transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:text-border aria-disabled:pointer-events-none aria-disabled:text-border dark:disabled:text-foreground/40 dark:aria-disabled:text-foreground/40';

function paginationLinkClassName(isActive?: boolean): string {
    return cn(
        'flex size-9 shrink-0 items-center justify-center rounded-full px-1.5 text-sm font-semibold text-foreground transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
        isActive &&
            'bg-foreground text-white hover:bg-foreground dark:text-background',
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
                'flex size-9 shrink-0 items-center justify-center text-sm font-semibold text-body',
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
