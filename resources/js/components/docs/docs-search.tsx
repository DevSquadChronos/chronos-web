import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import { buildDocsSearchIndex, searchDocs } from '@/lib/docs-search';
import type { DocsSearchHit } from '@/lib/docs-search';
import type { DocsSearchEntry } from '@/types/docs';

type Props = {
    readonly indexUrl: string;
    readonly className?: string;
};

const MAX_RESULTS = 8;
const SNIPPET_RADIUS = 60;

function termPattern(terms: string[]): RegExp {
    const alternatives = terms
        .map((term) => term.replaceAll(/[.*+?^${}()|[\]\\]/g, String.raw`\$&`))
        .join('|');

    return new RegExp(
        String.raw`(?<![\p{L}\p{N}])(${alternatives})(?![\p{L}\p{N}])`,
        'giu',
    );
}

function snippet(text: string, terms: string[]): string {
    const position =
        terms.length > 0 ? termPattern(terms).exec(text)?.index : undefined;

    if (position === undefined) {
        return text.slice(0, SNIPPET_RADIUS * 2);
    }

    const start = Math.max(0, position - SNIPPET_RADIUS);
    const end = Math.min(text.length, position + SNIPPET_RADIUS);

    return `${start > 0 ? '…' : ''}${text.slice(start, end)}${end < text.length ? '…' : ''}`;
}

function Highlight({
    text,
    terms,
}: {
    readonly text: string;
    readonly terms: string[];
}) {
    if (terms.length === 0) {
        return text;
    }

    return text.split(termPattern(terms)).map((part, index) =>
        index % 2 === 1 ? (
            <mark
                key={`${index}-${part}`}
                className="bg-transparent font-bold text-green-600 dark:text-green-400"
            >
                {part}
            </mark>
        ) : (
            part
        ),
    );
}

export default function DocsSearch({ indexUrl, className }: Props) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [entries, setEntries] = useState<DocsSearchEntry[] | null>(null);
    const [active, setActive] = useState(0);
    const [failed, setFailed] = useState(false);
    const loading = useRef(false);
    const container = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open || entries !== null || loading.current) {
            return;
        }

        loading.current = true;
        setFailed(false);

        fetch(indexUrl, { headers: { Accept: 'application/json' } })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`Docs search index: ${response.status}`);
                }

                return response.json() as Promise<DocsSearchEntry[]>;
            })
            .then(setEntries)
            .catch(() => setFailed(true))
            .finally(() => {
                loading.current = false;
            });
    }, [open, entries, indexUrl]);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const target = event.target;
            const isTyping =
                target instanceof HTMLInputElement ||
                target instanceof HTMLTextAreaElement ||
                target instanceof HTMLSelectElement ||
                (target instanceof HTMLElement && target.isContentEditable);

            if (
                event.key === '/' &&
                !isTyping &&
                !event.metaKey &&
                !event.ctrlKey &&
                !event.altKey
            ) {
                event.preventDefault();
                container.current?.querySelector('input')?.focus();
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, []);

    const index = useMemo(
        () => (entries === null ? null : buildDocsSearchIndex(entries)),
        [entries],
    );

    const results: DocsSearchHit[] = useMemo(() => {
        const trimmed = query.trim();

        if (index === null || trimmed === '') {
            return [];
        }

        return searchDocs(index, trimmed, MAX_RESULTS);
    }, [index, query]);

    const close = () => {
        setOpen(false);
        setQuery('');
        setActive(0);
    };

    const go = (result: DocsSearchHit | undefined) => {
        if (result === undefined) {
            return;
        }

        router.visit(result.entry.url);
        close();
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((current) =>
                Math.max(0, Math.min(current + 1, results.length - 1)),
            );
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((current) => Math.max(current - 1, 0));
        } else if (event.key === 'Enter' && !event.nativeEvent.isComposing) {
            go(results[active]);
        } else if (event.key === 'Escape') {
            close();
            event.currentTarget.blur();
        }
    };

    const panelMessage = (): string | null => {
        if (failed && index === null) {
            return t('Search is unavailable right now. Try again.');
        }

        if (results.length === 0) {
            return t('No results for {{query}}', { query: query.trim() });
        }

        return null;
    };
    const message = panelMessage();

    const showPanel = open && query.trim() !== '' && (index !== null || failed);

    return (
        <div
            ref={container}
            className={className}
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) {
                    setOpen(false);
                }
            }}
        >
            <div className="relative">
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    type="search"
                    value={query}
                    placeholder={t('Search docs')}
                    aria-label={t('Search docs')}
                    autoComplete="off"
                    className="h-9 pl-8"
                    onFocus={() => setOpen(true)}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                        setOpen(true);
                    }}
                    onKeyDown={onKeyDown}
                />
            </div>

            {showPanel && (
                <ul className="absolute inset-x-4 top-full z-50 mt-1 max-h-96 overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md sm:inset-x-auto sm:right-0 sm:w-[28rem]">
                    {message === null ? (
                        results.map((result, position) => (
                            <li key={result.entry.id}>
                                <button
                                    type="button"
                                    className={`flex w-full flex-col items-start rounded-sm px-3 py-2 text-left text-sm ${position === active ? 'bg-accent text-accent-foreground' : 'hover:bg-muted'}`}
                                    onMouseEnter={() => setActive(position)}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => go(result)}
                                >
                                    <span className="text-xs text-muted-foreground">
                                        <Highlight
                                            text={[
                                                result.entry.section,
                                                result.entry.page,
                                                result.entry.heading,
                                                result.entry.subheading,
                                            ]
                                                .filter(Boolean)
                                                .join(' › ')}
                                            terms={result.terms}
                                        />
                                    </span>
                                    <span className="line-clamp-2 text-sm">
                                        <Highlight
                                            text={snippet(
                                                result.entry.text,
                                                result.terms,
                                            )}
                                            terms={result.terms}
                                        />
                                    </span>
                                </button>
                            </li>
                        ))
                    ) : (
                        <li className="px-3 py-2 text-sm text-muted-foreground">
                            {message}
                        </li>
                    )}
                </ul>
            )}
        </div>
    );
}
