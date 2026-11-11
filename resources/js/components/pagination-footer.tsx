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
    if (paginator.total === 0) {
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

    const previousLink = paginator.links.find((link) =>
        link.label.includes('Previous'),
    );
    const nextLink = paginator.links.find((link) =>
        link.label.includes('Next'),
    );
    const numberLinks = paginator.links.filter(
        (link) =>
            !link.label.includes('Previous') && !link.label.includes('Next'),
    );

    return (
        <div
            className={cn(
                'flex flex-col gap-3 border-t border-border p-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between',
                className,
            )}
        >
            <p className="hidden text-[13px]/[18px] font-medium text-muted-foreground @min-[640px]:block">
                {paginator.from ?? 0}–{paginator.to ?? 0} of {paginator.total}{' '}
                entries
            </p>
            <Pagination className="mx-auto w-fit @min-[640px]:mx-0">
                <PaginationContent className="gap-2">
                    {previousLink && (
                        <PaginationItem>
                            <PaginationPrevious
                                href={previousLink.url ?? '#'}
                                aria-disabled={!previousLink.url}
                                onClick={(event) =>
                                    goTo(event, previousLink.url)
                                }
                            />
                        </PaginationItem>
                    )}

                    <PaginationItem className="@min-[640px]:hidden">
                        <span className="px-1 text-sm whitespace-nowrap text-muted-foreground">
                            Page {paginator.current_page} of{' '}
                            {paginator.last_page}
                        </span>
                    </PaginationItem>

                    <PaginationItem className="hidden @min-[640px]:block">
                        <PaginationContent>
                            {numberLinks.map((link, index) => {
                                if (link.label === '...') {
                                    return (
                                        <PaginationItem
                                            key={`ellipsis-${index}`}
                                        >
                                            <PaginationEllipsis />
                                        </PaginationItem>
                                    );
                                }

                                return (
                                    <PaginationItem key={`page-${link.label}`}>
                                        <PaginationLink
                                            href={link.url ?? '#'}
                                            isActive={link.active}
                                            onClick={(event) =>
                                                goTo(event, link.url)
                                            }
                                        >
                                            {link.label}
                                        </PaginationLink>
                                    </PaginationItem>
                                );
                            })}
                        </PaginationContent>
                    </PaginationItem>

                    {nextLink && (
                        <PaginationItem>
                            <PaginationNext
                                href={nextLink.url ?? '#'}
                                aria-disabled={!nextLink.url}
                                onClick={(event) => goTo(event, nextLink.url)}
                            />
                        </PaginationItem>
                    )}
                </PaginationContent>
            </Pagination>
        </div>
    );
}
