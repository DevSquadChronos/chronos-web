import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { DocsHeading } from '@/types/docs';

type Props = {
    readonly headings: DocsHeading[];
};

export default function DocsTableOfContents({ headings }: Props) {
    const { t } = useTranslation();

    if (headings.length === 0) {
        return null;
    }

    return (
        <nav aria-label={t('On this page')}>
            <h2 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                {t('On this page')}
            </h2>
            <ul className="space-y-1.5 border-l border-border">
                {headings.map((heading) => (
                    <li key={heading.id}>
                        <a
                            href={`#${heading.id}`}
                            className={cn(
                                'block border-l border-transparent py-0.5 text-sm text-muted-foreground transition-colors hover:text-foreground',
                                heading.level === 3 ? 'pl-7' : 'pl-3',
                            )}
                        >
                            {heading.text}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
