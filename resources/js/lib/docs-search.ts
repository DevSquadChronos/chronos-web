import type { DocsSearchEntry } from '@/types/docs';

export type DocsSearchHit = {
    readonly entry: DocsSearchEntry;
    readonly score: number;
    readonly terms: string[];
};

export type DocsSearchResult = {
    readonly hits: DocsSearchHit[];
    /** Every word the visitor typed, filler included, for highlighting the short path line. */
    readonly queryWords: string[];
};

type IndexedEntry = {
    readonly entry: DocsSearchEntry;
    readonly fields: ReadonlyArray<{
        readonly isPage: boolean;
        readonly weight: number;
        readonly tokens: string[];
    }>;
};

export type DocsSearchIndex = readonly IndexedEntry[];

const MIN_PREFIX_LENGTH = 3;
const MIN_RELATIVE_SCORE = 0.4;
const PREFIX_FACTOR = 0.6;
const MAX_FIELD_QUALITY = 2;

const STOP_WORDS = new Set(
    (
        'a an and are as at be but by can could do does for from has have how i if in into is it its me my no not of on ' +
        'or our should so than that the their then there these they this to was we what when where which who whom why will with would you your ' +
        'o os um uma uns umas de da dos das em na nos nas por para com sem que quem como quando onde qual quais e ou se ' +
        'el la los las un una unos unas del al en con sin quien cuando donde cual cuales y'
    ).split(' '),
);

export function tokenize(text: string): string[] {
    return text
        .normalize('NFD')
        .replaceAll(/\p{M}/gu, '')
        .toLowerCase()
        .split(/[^\p{L}\p{N}]+/u)
        .filter((token) => token !== '');
}

export function buildDocsSearchIndex(
    entries: readonly DocsSearchEntry[],
): DocsSearchIndex {
    return entries.map((entry) => ({
        entry,
        fields: [
            {
                isPage: false,
                weight: 3,
                tokens: tokenize(entry.subheading ?? ''),
            },
            { isPage: false, weight: 3, tokens: tokenize(entry.heading ?? '') },
            { isPage: true, weight: 2, tokens: tokenize(entry.page) },
            { isPage: false, weight: 1, tokens: tokenize(entry.text) },
        ],
    }));
}

function scoreTerm(
    indexed: IndexedEntry,
    term: string,
): { score: number; ownScore: number; matched: string[] } {
    let score = 0;
    let ownScore = 0;
    const matched: string[] = [];

    for (const { isPage, weight, tokens } of indexed.fields) {
        let quality = 0;

        for (const token of tokens) {
            if (token === term) {
                quality += 1;
                matched.push(token);
            } else if (
                term.length >= MIN_PREFIX_LENGTH &&
                token.startsWith(term)
            ) {
                quality += PREFIX_FACTOR;
                matched.push(token);
            }
        }

        // Repeating a word adds little, so a long body cannot outrank a heading that names the word.
        const gained = weight * Math.min(quality, MAX_FIELD_QUALITY);

        score += gained;

        if (!isPage) {
            ownScore += gained;
        }
    }

    return { score, ownScore, matched };
}

function run(
    index: DocsSearchIndex,
    terms: string[],
    requireAll: boolean,
): DocsSearchHit[] {
    const hits: DocsSearchHit[] = [];
    // Pages already listed at page level: their intro matched, or only their title did.
    const listedPages = new Set<string>();

    for (const indexed of index) {
        let score = 0;
        let ownScore = 0;
        let matchedTerms = 0;
        const matched = new Set<string>();

        for (const term of terms) {
            const result = scoreTerm(indexed, term);

            if (result.score > 0) {
                matchedTerms += 1;
                score += result.score;
                ownScore += result.ownScore;
                result.matched.forEach((token) => matched.add(token));
            }
        }

        if (matchedTerms === 0 || (requireAll && matchedTerms < terms.length)) {
            continue;
        }

        const pageId = indexed.entry.id.split('#')[0];

        if (ownScore === 0) {
            // Only the page title matched, so every part of that page would match alike: list the page once.
            if (listedPages.has(pageId)) {
                continue;
            }

            listedPages.add(pageId);

            hits.push({
                entry: {
                    ...indexed.entry,
                    heading: null,
                    subheading: null,
                    url: indexed.entry.url.split('#')[0],
                },
                score,
                terms: [...matched],
            });

            continue;
        }

        if (indexed.entry.heading === null) {
            listedPages.add(pageId);
        }

        hits.push({
            entry: indexed.entry,
            score,
            terms: [...matched],
        });
    }

    return hits.sort((first, second) => second.score - first.score);
}

/**
 * Every meaningful word must match; when nothing does, any word may. Hits scoring far below the best one are dropped.
 */
export function searchDocs(
    index: DocsSearchIndex,
    query: string,
    limit: number,
): DocsSearchResult {
    const words = tokenize(query);
    const meaningful = words.filter((word) => !STOP_WORDS.has(word));
    const terms = meaningful.length > 0 ? meaningful : words;

    if (terms.length === 0) {
        return { hits: [], queryWords: words };
    }

    let hits = run(index, terms, true);

    if (hits.length === 0) {
        hits = run(index, terms, false);
    }

    const top = hits[0]?.score ?? 0;

    return {
        hits: hits
            .filter((hit) => hit.score >= top * MIN_RELATIVE_SCORE)
            .slice(0, limit),
        queryWords: words,
    };
}

const fold = (text: string): string =>
    text.normalize('NFD').replaceAll(/\p{M}/gu, '').toLowerCase();

/**
 * Character ranges of `text` where a whole word equals one of `terms`, ignoring case and accents.
 * `terms` are tokens as `tokenize` returns them, and the ranges index the original, accented text.
 * A word from `phraseTerms` is kept only when it joins matched words, so "team members who track time"
 * reads as one phrase.
 */
export function findMatches(
    text: string,
    terms: readonly string[],
    phraseTerms: readonly string[] = [],
): Array<readonly [number, number]> {
    const strong = new Set(terms);
    const phrase = new Set(phraseTerms);

    const words = [...text.matchAll(/[\p{L}\p{N}]+/gu)]
        .map((match) => ({
            start: match.index,
            end: match.index + match[0].length,
            word: fold(match[0]),
        }))
        .filter(({ word }) => strong.has(word) || phrase.has(word))
        .map((found) => ({ ...found, keep: strong.has(found.word) }));

    const joins = (before: number, after: number): boolean =>
        text.slice(before, after).trim() === '';

    for (let i = 1; i < words.length; i++) {
        words[i].keep ||=
            words[i - 1].keep && joins(words[i - 1].end, words[i].start);
    }

    for (let i = words.length - 2; i >= 0; i--) {
        words[i].keep ||=
            words[i + 1].keep && joins(words[i].end, words[i + 1].start);
    }

    return words
        .filter(({ keep }) => keep)
        .map(({ start, end }) => [start, end] as const);
}
