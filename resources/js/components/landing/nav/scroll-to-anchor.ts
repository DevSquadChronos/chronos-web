/**
 * Moves to an in-page anchor and keeps the hash in the URL. The browser glides there (or jumps, under
 * reduced motion) and stops at the target's `scroll-margin-top`. Focus moves to the target, made
 * focusable from script when it isn't, so the next Tab continues inside it.
 *
 * The current history state is kept: Inertia stores the page there, and Back would not return to
 * this page if it were cleared.
 */
export function scrollToAnchor(id: string, reducedMotion: boolean): void {
    const target = document.getElementById(id);

    globalThis.history.replaceState(globalThis.history.state, '', `#${id}`);

    if (!target) {
        return;
    }

    if (!target.hasAttribute('tabindex')) {
        target.tabIndex = -1;
    }

    target.focus({ preventScroll: true });
    target.scrollIntoView({
        behavior: reducedMotion ? 'instant' : 'smooth',
        block: 'start',
    });
}
