import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { cn } from '@/lib/utils';
import { show } from '@/routes/docs/api';
import type {
    DocsNavEntry,
    DocsNavGroup,
    DocsNavSection,
    DocsPageLink,
} from '@/types/docs';

type Props = {
    readonly navigation: DocsNavSection[];
    readonly currentSlug: string;
    readonly onNavigate?: () => void;
};

type PageLinkProps = {
    readonly page: DocsPageLink;
    readonly currentSlug: string;
    readonly onNavigate?: () => void;
    readonly nested?: boolean;
};

function isGroup(entry: DocsNavEntry): entry is DocsNavGroup {
    return 'group' in entry;
}

function DocsPageNavLink({
    page,
    currentSlug,
    onNavigate,
    nested = false,
}: PageLinkProps) {
    const isCurrent = page.slug === currentSlug;

    return (
        <Link
            href={show(page.slug)}
            onClick={onNavigate}
            aria-current={isCurrent ? 'page' : undefined}
            className={cn(
                'block rounded-md px-2 py-1.5 text-sm transition-colors',
                nested && 'pl-3',
                isCurrent
                    ? 'bg-accent font-medium text-accent-foreground'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
            )}
        >
            {page.title}
        </Link>
    );
}

function DocsNavGroupMenu({
    group,
    currentSlug,
    onNavigate,
}: {
    readonly group: DocsNavGroup;
    readonly currentSlug: string;
    readonly onNavigate?: () => void;
}) {
    const containsCurrent = group.pages.some(
        (page) => page.slug === currentSlug,
    );
    const [open, setOpen] = useState(containsCurrent);
    const [wasCurrent, setWasCurrent] = useState(containsCurrent);

    if (containsCurrent !== wasCurrent) {
        setWasCurrent(containsCurrent);

        if (containsCurrent) {
            setOpen(true);
        }
    }

    return (
        <Collapsible open={open} onOpenChange={setOpen}>
            <CollapsibleTrigger className="group flex w-full items-center justify-between rounded-md px-2 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground">
                {group.group}
                <ChevronRight
                    aria-hidden="true"
                    className="size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-90"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="mt-0.5 ml-2 space-y-0.5 border-l border-border pl-1">
                    {group.pages.map((page) => (
                        <li key={page.slug}>
                            <DocsPageNavLink
                                page={page}
                                currentSlug={currentSlug}
                                onNavigate={onNavigate}
                                nested
                            />
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

export default function DocsSidebarNav({
    navigation,
    currentSlug,
    onNavigate,
}: Props) {
    return (
        <nav aria-label="API documentation" className="space-y-6">
            {navigation.map((section) => (
                <div key={section.section}>
                    <h2 className="mb-2 px-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        {section.section}
                    </h2>
                    <ul className="space-y-0.5">
                        {section.pages.map((entry) => (
                            <li key={isGroup(entry) ? entry.group : entry.slug}>
                                {isGroup(entry) ? (
                                    <DocsNavGroupMenu
                                        group={entry}
                                        currentSlug={currentSlug}
                                        onNavigate={onNavigate}
                                    />
                                ) : (
                                    <DocsPageNavLink
                                        page={entry}
                                        currentSlug={currentSlug}
                                        onNavigate={onNavigate}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
