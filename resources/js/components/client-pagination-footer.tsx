import {
    PAGINATION_STEP_CLASSES,
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    paginationLinkClassName,
} from '@/components/ui/pagination';

type Props = {
    readonly page: number;
    readonly perPage: number;
    readonly total: number;
    readonly onPageChange: (page: number) => void;
};

function visiblePages(page: number, pageCount: number): (number | 'gap')[] {
    if (pageCount <= 7) {
        return Array.from({ length: pageCount }, (_, index) => index + 1);
    }

    const near = [1, page - 1, page, page + 1, pageCount].filter(
        (candidate, index, all) =>
            candidate >= 1 &&
            candidate <= pageCount &&
            all.indexOf(candidate) === index,
    );

    return near
        .sort((a, b) => a - b)
        .flatMap((candidate, index, sorted) =>
            index > 0 && candidate - sorted[index - 1] > 1
                ? (['gap', candidate] as const)
                : [candidate],
        );
}

export default function ClientPaginationFooter({
    page,
    perPage,
    total,
    onPageChange,
}: Props) {
    const pageCount = Math.ceil(total / perPage);

    if (pageCount <= 1) {
        return null;
    }

    const from = (page - 1) * perPage + 1;
    const to = Math.min(page * perPage, total);

    return (
        <div className="flex flex-col gap-3 border-t border-slate-200 px-5 py-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between dark:border-slate-700">
            <p className="hidden text-sm text-muted-foreground @min-[640px]:block">
                Showing {from}–{to} of {total}
            </p>
            <Pagination className="mx-auto w-fit @min-[640px]:mx-0">
                <PaginationContent className="gap-3">
                    <PaginationItem>
                        <button
                            type="button"
                            aria-label="Go to previous page"
                            disabled={page === 1}
                            onClick={() => onPageChange(page - 1)}
                            className={PAGINATION_STEP_CLASSES}
                        >
                            Previous
                        </button>
                    </PaginationItem>

                    <PaginationItem>
                        <PaginationContent>
                            {visiblePages(page, pageCount).map(
                                (candidate, index) =>
                                    candidate === 'gap' ? (
                                        <PaginationItem key={`gap-${index}`}>
                                            <PaginationEllipsis />
                                        </PaginationItem>
                                    ) : (
                                        <PaginationItem
                                            key={`page-${candidate}`}
                                        >
                                            <button
                                                type="button"
                                                aria-current={
                                                    candidate === page
                                                        ? 'page'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    onPageChange(candidate)
                                                }
                                                className={paginationLinkClassName(
                                                    candidate === page,
                                                )}
                                            >
                                                {candidate}
                                            </button>
                                        </PaginationItem>
                                    ),
                            )}
                        </PaginationContent>
                    </PaginationItem>

                    <PaginationItem>
                        <button
                            type="button"
                            aria-label="Go to next page"
                            disabled={page === pageCount}
                            onClick={() => onPageChange(page + 1)}
                            className={PAGINATION_STEP_CLASSES}
                        >
                            Next
                        </button>
                    </PaginationItem>
                </PaginationContent>
            </Pagination>
        </div>
    );
}
