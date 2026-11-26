import { useEffect, useRef } from 'react';

type Props = {
    readonly html: string;
};

const COPIED_LABEL_MS = 2000;

export default function DocsArticle({ html }: Props) {
    const articleRef = useRef<HTMLElement>(null);

    useEffect(() => {
        const article = articleRef.current;

        if (!article) {
            return;
        }

        let resetTimer: ReturnType<typeof setTimeout> | undefined;

        const handleClick = (event: MouseEvent) => {
            const button = (event.target as Element).closest<HTMLButtonElement>(
                '[data-copy-code]',
            );
            const code = button
                ?.closest('.docs-code')
                ?.querySelector('pre')?.textContent;

            const clipboard = globalThis.navigator.clipboard as
                | Clipboard
                | undefined;

            if (!button || code == null || !clipboard) {
                return;
            }

            const flashLabel = (label: string) => {
                button.textContent = label;
                clearTimeout(resetTimer);
                resetTimer = setTimeout(() => {
                    button.textContent = 'Copy';
                }, COPIED_LABEL_MS);
            };

            clipboard
                .writeText(code)
                .then(() => flashLabel('Copied'))
                .catch(() => flashLabel('Copy failed'));
        };

        article.addEventListener('click', handleClick);

        return () => {
            article.removeEventListener('click', handleClick);
            clearTimeout(resetTimer);
        };
    }, [html]);

    return (
        <article
            ref={articleRef}
            className="docs-prose"
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}
