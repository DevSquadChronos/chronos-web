import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import {
    buildDocsSearchIndex,
    findMatches,
    searchDocs,
    tokenize,
} from '@/lib/docs-search';
import type { DocsSearchHit } from '@/lib/docs-search';
import type { DocsSearchEntry } from '@/types/docs';

type Props = {
    readonly indexUrl: string;
    readonly className?: string;
};

const MAX_RESULTS = 8;
const SNIPPET_LENGTH = 160;
const SNIPPET_LEAD = 30;

function snippet(text: string, terms: string[]): string {
    const matches = findMatches(text, terms).map(([start, end]) => ({
        start,
        end,
        word: tokenize(text.slice(start, end)).join(' '),
    }));

    if (matches.length === 0) {
        return text.slice(0, SNIPPET_LENGTH);
    }

    // Show the tightest passage that contains every matched word, so a typed sentence lands on that sentence.
    const wanted = new Set(matches.map((match) => match.word)).size;
    let from = matches[0].start;
    let shortest = Infinity;

    matches.forEach((first, index) => {
        const seen = new Set<string>();

        for (const match of matches.slice(index)) {
            seen.add(match.word);

            if (seen.size === wanted) {
                if (match.end - first.start < shortest) {
                    shortest = match.end - first.start;
                    from = first.start;
                }

                break;
            }
        }
    });

    const start = Math.max(0, from - SNIPPET_LEAD);
    const end = Math.min(
        text.length,
        start + Math.max(SNIPPET_LENGTH, shortest + SNIPPET_LEAD),
    );

    return `${start > 0 ? '…' : ''}${text.slice(start, end)}${end < text.length ? '…' : ''}`;
}

function Highlight({
    text,
    terms,
    phraseTerms = [],
}: {
    readonly text: string;
    readonly terms: string[];
    readonly phraseTerms?: string[];
}) {
    const parts: ReactNode[] = [];
    let cursor = 0;

    for (const [start, end] of findMatches(text, terms, phraseTerms)) {
        parts.push(
            text.slice(cursor, start),
            <mark
                key={start}
                className="bg-transparent font-bold text-green-600 dark:text-green-400"
            >
                {text.slice(start, end)}
            </mark>,
        );
        cursor = end;
    }

    parts.push(text.slice(cursor));

    return parts;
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
    const activeRow = useRef<HTMLButtonElement>(null);
    const listId = useId();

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

    const { hits: results, queryWords } = useMemo(() => {
        const trimmed = query.trim();

        if (index === null || trimmed === '') {
            return { hits: [], queryWords: [] };
        }

        return searchDocs(index, trimmed, MAX_RESULTS);
    }, [index, query]);

    useEffect(() => {
        activeRow.current?.scrollIntoView({ block: 'nearest' });
    }, [active, results]);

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

        if (index === null) {
            return t('Loading…');
        }

        if (results.length === 0) {
            return t('No results for {{query}}', { query: query.trim() });
        }

        return null;
    };
    const message = panelMessage();

    const showPanel = open && query.trim() !== '';
    const optionId = (position: number): string => `${listId}-${position}`;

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
                    aria-keyshortcuts="/"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded={showPanel}
                    aria-controls={showPanel ? listId : undefined}
                    aria-activedescendant={
                        showPanel && message === null
                            ? optionId(active)
                            : undefined
                    }
                    className="h-9 pl-8"
                    onFocus={() => setOpen(true)}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                        setOpen(true);
                    }}
                    onKeyDown={onKeyDown}
                />
                {query === '' && (
                    <kbd
                        aria-hidden="true"
                        className="pointer-events-none absolute top-1/2 right-2 hidden h-5 -translate-y-1/2 items-center rounded border border-border bg-muted px-1.5 font-sans text-xs text-muted-foreground sm:inline-flex"
                    >
                        /
                    </kbd>
                )}
            </div>

            {showPanel && (
                <div
                    id={listId}
                    className="absolute inset-x-4 top-full z-50 mt-1 max-h-96 overflow-y-auto rounded-md border border-border bg-popover p-1 text-popover-foreground shadow-md sm:inset-x-auto sm:right-0 sm:w-[28rem]"
                >
                    {message === null ? (
                        <ul role="listbox" aria-label={t('Search docs')}>
                            {results.map((result, position) => (
                                <li key={result.entry.id} role="presentation">
                                    <button
                                        ref={
                                            position === active
                                                ? activeRow
                                                : undefined
                                        }
                                        id={optionId(position)}
                                        type="button"
                                        role="option"
                                        aria-selected={position === active}
                                        tabIndex={-1}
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
                                                terms={[
                                                    ...result.terms,
                                                    ...queryWords,
                                                ]}
                                            />
                                        </span>
                                        <span className="line-clamp-2 text-sm">
                                            <Highlight
                                                text={snippet(
                                                    result.entry.text,
                                                    result.terms,
                                                )}
                                                terms={result.terms}
                                                phraseTerms={queryWords}
                                            />
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p
                            role="status"
                            className="px-3 py-2 text-sm text-muted-foreground"
                        >
                            {message}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
