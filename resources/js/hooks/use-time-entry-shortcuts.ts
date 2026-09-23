import { useEffect } from 'react';
import type { RefObject } from 'react';

type Options = {
    readonly container: RefObject<HTMLElement | null>;
    readonly editing: boolean;
    readonly onEditFocused: (entryId: number) => void;
    readonly onCommit: () => void;
    readonly onCancel: () => void;
};

const EDIT_BUTTON_SELECTOR = '[data-entry-edit]';

export function useTimeEntryShortcuts({
    container,
    editing,
    onEditFocused,
    onCommit,
    onCancel,
}: Options) {
    useEffect(() => {
        const handle = (event: KeyboardEvent) => {
            const root = container.current;
            const target = event.target;

            if (root === null || !(target instanceof HTMLElement)) {
                return;
            }

            if (!root.contains(target)) {
                return;
            }

            if (editing) {
                handleWhileEditing(event, target, onCommit, onCancel);

                return;
            }

            if (isTypingSurface(target)) {
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                moveFocus(root, target, event.key === 'ArrowDown' ? 1 : -1);

                return;
            }

            if (event.key === 'e' || event.key === 'Enter') {
                const entryId = focusedEntryId(target);

                if (entryId !== null) {
                    event.preventDefault();
                    onEditFocused(entryId);
                }
            }
        };

        globalThis.addEventListener('keydown', handle);

        return () => globalThis.removeEventListener('keydown', handle);
    }, [container, editing, onCancel, onCommit, onEditFocused]);
}

function handleWhileEditing(
    event: KeyboardEvent,
    target: HTMLElement,
    onCommit: () => void,
    onCancel: () => void,
) {
    if (target.getAttribute('aria-expanded') === 'true') {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        onCancel();

        return;
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        onCommit();
    }
}

function isTypingSurface(element: HTMLElement): boolean {
    return (
        element instanceof HTMLInputElement ||
        element instanceof HTMLTextAreaElement ||
        element.isContentEditable
    );
}

function focusedEntryId(element: HTMLElement): number | null {
    const row = element.closest<HTMLElement>('[data-entry-id]');
    const raw = row?.dataset.entryId;

    return raw === undefined ? null : Number(raw);
}

function moveFocus(root: HTMLElement, target: HTMLElement, step: number) {
    const buttons = [
        ...root.querySelectorAll<HTMLElement>(EDIT_BUTTON_SELECTOR),
    ];

    if (buttons.length === 0) {
        return;
    }

    const current = buttons.indexOf(
        target.closest<HTMLElement>(EDIT_BUTTON_SELECTOR) ?? target,
    );

    const next = current === -1 ? 0 : current + step;

    buttons[Math.min(buttons.length - 1, Math.max(0, next))]?.focus();
}
