import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { Paginator } from '@/types';

interface PaginationProps {
    readonly paginator: Paginator;
    readonly className?: string;
}

function navigate(url: string | null) {
    if (url) router.get(url, {}, { preserveScroll: true });
}

function Pagination({ paginator, className }: PaginationProps) {
    if (paginator.last_page <= 1) return null;

    const prevLink = paginator.links[0];
    const nextLink = paginator.links.at(-1)!;
    const pageLinks = paginator.links.slice(1, -1);

    return (
        <nav
            role="navigation"
            aria-label="Pagination Navigation"
            className={cn('flex items-center justify-between my-4', className)}
        >
            {/* Mobile */}
            <div className="flex justify-between flex-1 sm:hidden">
                <button
                    className={cn(
                        'relative inline-flex items-center px-4 py-2 text-sm font-medium leading-5 rounded-md border border-base-300',
                        prevLink.url
                            ? 'text-base-content bg-base-100 hover:bg-base-200 transition ease-in-out duration-150 cursor-pointer'
                            : 'text-base-content/40 bg-base-100 cursor-default',
                    )}
                    onClick={() => navigate(prevLink.url)}
                    disabled={!prevLink.url}
                >
                    Previous
                </button>
                <button
                    className={cn(
                        'relative inline-flex items-center px-4 py-2 text-sm font-medium leading-5 rounded-md border border-base-300',
                        nextLink.url
                            ? 'text-base-content bg-base-100 hover:bg-base-200 transition ease-in-out duration-150 cursor-pointer'
                            : 'text-base-content/40 bg-base-100 cursor-default',
                    )}
                    onClick={() => navigate(nextLink.url)}
                    disabled={!nextLink.url}
                >
                    Next
                </button>
            </div>

            {/* Desktop */}
            <div className="hidden sm:flex w-full justify-between items-center">
                <div className="flex items-center">
                    <p className="text-sm text-base-content/70 leading-5">
                        Showing{' '}
                        {paginator.from ? (
                            <>
                                <span className="font-semibold">{paginator.from}</span>
                                {' to '}
                                <span className="font-semibold">{paginator.to}</span>
                            </>
                        ) : (
                            paginator.total
                        )}{' '}
                        of <span className="font-medium">{paginator.total}</span> results
                    </p>
                </div>

                <div>
                    <span className="relative z-0 flex rounded-md">
                        <button
                            className={cn(
                                'relative inline-flex items-center px-2 py-2 text-sm font-medium leading-5 rounded-l-md border border-base-300 transition ease-in-out duration-150',
                                prevLink.url
                                    ? 'text-base-content/60 bg-base-100 hover:bg-base-200 cursor-pointer'
                                    : 'text-base-content/20 bg-base-100 cursor-default',
                            )}
                            onClick={() => navigate(prevLink.url)}
                            disabled={!prevLink.url}
                            aria-label="Previous page"
                        >
                            <ChevronLeft className="w-5 h-5" />
                        </button>

                        {pageLinks.map((link, i) => {
                            const key = `${link.label}-${i}`;

                            return link.active ? (
                                <span key={key} aria-current="page">
                                    <span className="relative inline-flex items-center px-4 py-2 -ml-px text-sm bg-primary border border-base-300 cursor-default leading-5 text-primary-content font-medium">
                                        {link.label}
                                    </span>
                                </span>
                            ) : (
                                <button
                                    key={key}
                                    className="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-base-content bg-base-100 border border-base-300 leading-5 hover:bg-base-200 transition ease-in-out duration-150 cursor-pointer"
                                    onClick={() => navigate(link.url)}
                                    disabled={!link.url}
                                >
                                    {link.label}
                                </button>
                            );
                        })}

                        <button
                            className={cn(
                                'relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium leading-5 rounded-r-md border border-base-300 transition ease-in-out duration-150',
                                nextLink.url
                                    ? 'text-base-content/60 bg-base-100 hover:bg-base-200 cursor-pointer'
                                    : 'text-base-content/20 bg-base-100 cursor-default',
                            )}
                            onClick={() => navigate(nextLink.url)}
                            disabled={!nextLink.url}
                            aria-label="Next page"
                        >
                            <ChevronRight className="w-5 h-5" />
                        </button>
                    </span>
                </div>
            </div>
        </nav>
    );
}

export { Pagination };
