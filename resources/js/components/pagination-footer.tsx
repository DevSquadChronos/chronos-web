import { router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { number } = useFormat();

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

    // Laravel lists Previous first and Next last. Their labels are localized
    // on the server, so the links are matched by position instead of text.
    const hasStepLinks = paginator.links.length > 1;
    const previousLink = hasStepLinks ? paginator.links[0] : undefined;
    const nextLink = hasStepLinks ? paginator.links.at(-1) : undefined;
    const numberLinks = hasStepLinks
        ? paginator.links.slice(1, -1)
        : paginator.links;

    return (
        <div
            className={cn(
                'flex flex-col gap-3 border-t border-border p-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between',
                className,
            )}
        >
            <p className="hidden text-[13px]/[18px] font-medium text-muted-foreground @min-[640px]:block">
                {t('{{from}}–{{to}} of {{total}} entries', {
                    count: paginator.total,
                    from: number(paginator.from ?? 0),
                    to: number(paginator.to ?? 0),
                    total: number(paginator.total),
                })}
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
                            {t('Page {{current}} of {{last}}', {
                                current: number(paginator.current_page),
                                last: number(paginator.last_page),
                            })}
                        </span>
                    </PaginationItem>

                    <PaginationItem className="hidden @min-[640px]:block">
                        <PaginationContent>
                            {numberLinks.map((link, index) => {
                                if (link.label === '...') {
                                    return (
                                        <PaginationItem
                                            key={`ellipsis-after-${numberLinks[index - 1]?.label ?? 'start'}`}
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
                                            {number(Number(link.label))}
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
