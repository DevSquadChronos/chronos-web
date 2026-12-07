import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import type { DocsPageLink } from '@/types/docs';

type Props = {
    readonly previous: DocsPageLink | null;
    readonly next: DocsPageLink | null;
};

const cardClasses =
    'group flex flex-1 flex-col gap-1 rounded-lg border border-border p-4 transition-colors hover:border-input hover:bg-muted';

export default function DocsPager({ previous, next }: Props) {
    const { t } = useTranslation();

    if (!previous && !next) {
        return null;
    }

    return (
        <nav
            aria-label={t('Pagination')}
            className="mt-16 flex flex-col gap-4 sm:flex-row"
        >
            {previous ? (
                <Link href={previous.url} className={cardClasses}>
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        <ChevronLeft className="size-3.5" />
                        {t('Previous')}
                    </span>
                    <span className="font-medium">{previous.title}</span>
                </Link>
            ) : (
                <span className="hidden flex-1 sm:block" />
            )}
            {next ? (
                <Link
                    href={next.url}
                    className={`${cardClasses} sm:items-end sm:text-right`}
                >
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        {t('Next')}
                        <ChevronRight className="size-3.5" />
                    </span>
                    <span className="font-medium">{next.title}</span>
                </Link>
            ) : (
                <span className="hidden flex-1 sm:block" />
            )}
        </nav>
    );
}
