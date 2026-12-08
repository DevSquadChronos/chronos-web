import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { DocsCollectionLink } from '@/types/docs';

type Props = {
    readonly collections: DocsCollectionLink[];
    readonly currentKey: string;
    readonly onNavigate?: () => void;
    readonly className?: string;
};

export default function DocsCollectionSwitcher({
    collections,
    currentKey,
    onNavigate,
    className,
}: Props) {
    const { t } = useTranslation();

    if (collections.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label={t('Documentation')}
            className={cn('flex gap-1', className)}
        >
            {collections.map((collection) => {
                const isCurrent = collection.key === currentKey;

                return (
                    <Link
                        key={collection.key}
                        href={collection.url}
                        onClick={onNavigate}
                        aria-current={isCurrent ? 'page' : undefined}
                        className={cn(
                            'rounded-md px-2.5 py-1.5 text-sm no-underline transition-colors',
                            isCurrent
                                ? 'bg-accent font-medium text-accent-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {collection.title}
                    </Link>
                );
            })}
        </nav>
    );
}
