import { useTranslation } from 'react-i18next';
import {
    PAGINATION_STEP_CLASSES,
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    paginationLinkClassName,
} from '@/components/ui/pagination';
import { useFormat } from '@/lib/format';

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
        .toSorted((a, b) => a - b)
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
    const { t } = useTranslation();
    const { number } = useFormat();
    const pageCount = Math.ceil(total / perPage);

    if (total === 0) {
        return null;
    }

    const from = (page - 1) * perPage + 1;
    const to = Math.min(page * perPage, total);

    return (
        <div className="flex flex-col gap-3 border-t border-border p-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between">
            <p className="hidden text-[13px]/[18px] font-medium text-muted-foreground @min-[640px]:block">
                {t('{{from}}–{{to}} of {{total}} entries', {
                    count: total,
                    from: number(from),
                    to: number(to),
                    total: number(total),
                })}
            </p>
            <Pagination className="mx-auto w-fit @min-[640px]:mx-0">
                <PaginationContent className="gap-2">
                    <PaginationItem>
                        <button
                            type="button"
                            aria-label={t('Go to previous page')}
                            disabled={page === 1}
                            onClick={() => onPageChange(page - 1)}
                            className={PAGINATION_STEP_CLASSES}
                        >
                            {t('Previous')}
                        </button>
                    </PaginationItem>

                    <PaginationItem>
                        <PaginationContent>
                            {visiblePages(page, pageCount).map(
                                (candidate, index, items) =>
                                    candidate === 'gap' ? (
                                        <PaginationItem
                                            key={`gap-before-${items[index + 1]}`}
                                        >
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
                                                {number(candidate)}
                                            </button>
                                        </PaginationItem>
                                    ),
                            )}
                        </PaginationContent>
                    </PaginationItem>

                    <PaginationItem>
                        <button
                            type="button"
                            aria-label={t('Go to next page')}
                            disabled={page === pageCount}
                            onClick={() => onPageChange(page + 1)}
                            className={PAGINATION_STEP_CLASSES}
                        >
                            {t('Next')}
                        </button>
                    </PaginationItem>
                </PaginationContent>
            </Pagination>
        </div>
    );
}
