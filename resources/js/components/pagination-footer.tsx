import { router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { cn } from '@/lib/utils';
import type { Paginator } from '@/types/pagination';

export default function PaginationFooter({
    paginator,
    only,
    className,
    preserveUrl = false,
}: {
    readonly paginator: Paginator<unknown>;
    readonly only: string[];
    readonly className?: string;
    readonly preserveUrl?: boolean;
}) {
    if (paginator.last_page <= 1) {
        return null;
    }

    function goTo(event: MouseEvent, url: string | null) {
        event.preventDefault();

        if (!url) {
            return;
        }

        router.visit(url, {
            only,
            preserveScroll: true,
            preserveState: true,
            preserveUrl,
        });
    }

    return (
        <div
            className={cn(
                'mt-4 flex flex-col gap-2 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between',
                className,
            )}
        >
            <p className="hidden text-sm text-muted-foreground @min-[640px]:block">
                Showing {paginator.from ?? 0}–{paginator.to ?? 0} of{' '}
                {paginator.total}
            </p>
            <Pagination className="mx-auto w-fit @min-[640px]:mx-0">
                <PaginationContent>
                    {paginator.links.map((link, index) => {
                        if (link.label.includes('Previous')) {
                            return (
                                <PaginationItem key="previous">
                                    <PaginationPrevious
                                        href={link.url ?? '#'}
                                        aria-disabled={!link.url}
                                        className={
                                            link.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goTo(event, link.url)
                                        }
                                    />
                                </PaginationItem>
                            );
                        }

                        if (link.label.includes('Next')) {
                            return (
                                <PaginationItem key="next">
                                    <PaginationNext
                                        href={link.url ?? '#'}
                                        aria-disabled={!link.url}
                                        className={
                                            link.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goTo(event, link.url)
                                        }
                                    />
                                </PaginationItem>
                            );
                        }

                        if (link.label === '...') {
                            return (
                                <PaginationItem key={`ellipsis-${index}`}>
                                    <PaginationEllipsis />
                                </PaginationItem>
                            );
                        }

                        return (
                            <PaginationItem key={`page-${link.label}`}>
                                <PaginationLink
                                    href={link.url ?? '#'}
                                    isActive={link.active}
                                    onClick={(event) => goTo(event, link.url)}
                                >
                                    {link.label}
                                </PaginationLink>
                            </PaginationItem>
                        );
                    })}
                </PaginationContent>
            </Pagination>
        </div>
    );
}
