import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { show } from '@/routes/docs/api';
import type { DocsNavSection } from '@/types/docs';

type Props = {
    readonly navigation: DocsNavSection[];
    readonly currentSlug: string;
    readonly onNavigate?: () => void;
};

export default function DocsSidebarNav({
    navigation,
    currentSlug,
    onNavigate,
}: Props) {
    return (
        <nav aria-label="API documentation" className="space-y-6">
            {navigation.map((group) => (
                <div key={group.section}>
                    <h2 className="mb-2 px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        {group.section}
                    </h2>
                    <ul className="space-y-0.5">
                        {group.pages.map((page) => {
                            const isCurrent = page.slug === currentSlug;

                            return (
                                <li key={page.slug}>
                                    <Link
                                        href={show(page.slug)}
                                        onClick={onNavigate}
                                        aria-current={
                                            isCurrent ? 'page' : undefined
                                        }
                                        className={cn(
                                            'block rounded-md px-2 py-1.5 text-sm transition-colors',
                                            isCurrent
                                                ? 'bg-accent font-medium text-accent-foreground'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        {page.title}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
