import { useEffect } from 'react';
import type { RefObject } from 'react';

type Options = {
    readonly container: RefObject<HTMLElement | null>;
    readonly editing: boolean;
    readonly onEditFocused: (entryId: number) => void;
    readonly onCommit: () => void;
    readonly onCancel: () => void;
    readonly onCommitAdding: () => void;
    readonly onCancelAdding: () => void;
};

const EDIT_BUTTON_SELECTOR = '[data-entry-edit]';

const ROW_SELECTOR = '[data-entry-id]';

const ADD_ROW_SELECTOR = '[data-add-row]';

export function useTimeEntryShortcuts({
    container,
    editing,
    onEditFocused,
    onCommit,
    onCancel,
    onCommitAdding,
    onCancelAdding,
}: Options) {
    useEffect(() => {
        const handle = (event: KeyboardEvent) => {
            const root = container.current;
            const target = event.target;

            if (root === null || !(target instanceof HTMLElement)) {
                return;
            }

            if (!root.contains(target)) {
                if (
                    editing ||
                    !isVerticalArrow(event.key) ||
                    !nothingFocused(target)
                ) {
                    return;
                }

                event.preventDefault();
                moveFocus(root, target, event.key === 'ArrowDown' ? 1 : -1);

                return;
            }

            if (editing) {
                handleWhileEditing(event, target, onCommit, onCancel);

                return;
            }

            if (target.closest(ADD_ROW_SELECTOR) !== null) {
                handleWhileEditing(
                    event,
                    target,
                    onCommitAdding,
                    onCancelAdding,
                );

                return;
            }

            if (isTypingSurface(target)) {
                return;
            }

            if (isVerticalArrow(event.key)) {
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
    }, [
        container,
        editing,
        onCancel,
        onCancelAdding,
        onCommit,
        onCommitAdding,
        onEditFocused,
    ]);
}

function handleWhileEditing(
    event: KeyboardEvent,
    target: HTMLElement,
    onCommit: () => void,
    onCancel: () => void,
) {
    if (
        event.defaultPrevented ||
        target.getAttribute('aria-expanded') === 'true'
    ) {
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

function isVerticalArrow(key: string): boolean {
    return key === 'ArrowDown' || key === 'ArrowUp';
}

function nothingFocused(target: HTMLElement): boolean {
    return (
        target === target.ownerDocument.body ||
        target === target.ownerDocument.documentElement
    );
}

function isTypingSurface(element: HTMLElement): boolean {
    return (
        element instanceof HTMLInputElement ||
        element instanceof HTMLTextAreaElement ||
        element.isContentEditable
    );
}

function focusedEntryId(element: HTMLElement): number | null {
    const row = element.closest<HTMLElement>(ROW_SELECTOR);
    const raw = row?.dataset.entryId;

    return raw === undefined ? null : Number(raw);
}

function moveFocus(root: HTMLElement, target: HTMLElement, step: number) {
    const buttons = [
        ...root.querySelectorAll<HTMLElement>(EDIT_BUTTON_SELECTOR),
    ].filter(isFocusable);

    if (buttons.length === 0) {
        return;
    }

    const current = currentIndex(buttons, target);
    const firstFromStep = step === 1 ? 0 : buttons.length - 1;
    const next = current === -1 ? firstFromStep : current + step;

    buttons[Math.min(buttons.length - 1, Math.max(0, next))]?.focus();
}

function currentIndex(
    buttons: readonly HTMLElement[],
    target: HTMLElement,
): number {
    const row = target.closest<HTMLElement>(ROW_SELECTOR);

    if (row === null) {
        return -1;
    }

    return buttons.findIndex((button) => button.closest(ROW_SELECTOR) === row);
}

function isFocusable(element: HTMLElement): boolean {
    return !(element instanceof HTMLButtonElement && element.disabled);
}
