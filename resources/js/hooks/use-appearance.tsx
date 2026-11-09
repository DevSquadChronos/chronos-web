import { useSyncExternalStore } from 'react';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

const APPEARANCE_VALUES: readonly Appearance[] = ['light', 'dark', 'system'];

const isAppearance = (value: unknown): value is Appearance =>
    APPEARANCE_VALUES.includes(value as Appearance);

export const nextAppearance = (mode: Appearance): Appearance =>
    APPEARANCE_VALUES[
        (APPEARANCE_VALUES.indexOf(mode) + 1) % APPEARANCE_VALUES.length
    ];

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'light';
let themeInitialized = false;

const prefersDark = (): boolean => {
    if (typeof globalThis.window === 'undefined') {
        return false;
    }

    return globalThis.matchMedia('(prefers-color-scheme: dark)').matches;
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const readStoredAppearance = (): Appearance | null => {
    if (typeof globalThis.window === 'undefined') {
        return null;
    }

    try {
        const stored = globalThis.localStorage.getItem('appearance');

        return isAppearance(stored) ? stored : null;
    } catch {
        return null;
    }
};

const getStoredAppearance = (): Appearance => readStoredAppearance() ?? 'light';

const saveAppearance = (mode: Appearance): void => {
    try {
        globalThis.localStorage.setItem('appearance', mode);
    } catch {
        // Storage can be blocked (private mode); the choice then lasts for this page only.
    }

    setCookie('appearance', mode);
};

const isDarkMode = (appearance: Appearance): boolean => {
    return appearance === 'dark' || (appearance === 'system' && prefersDark());
};

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(appearance);

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
    document.documentElement.dataset.appearance = appearance;
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => listeners.forEach((listener) => listener());

const mediaQuery = (): MediaQueryList | null => {
    if (typeof globalThis.window === 'undefined') {
        return null;
    }

    return globalThis.matchMedia('(prefers-color-scheme: dark)');
};

const handleSystemThemeChange = (): void => {
    applyTheme(currentAppearance);
    notify();
};

const handleStorageChange = (event: StorageEvent): void => {
    if (event.key !== null && event.key !== 'appearance') {
        return;
    }

    currentAppearance = getStoredAppearance();
    applyTheme(currentAppearance);
    notify();
};

export function initializeTheme(): void {
    if (typeof globalThis.window === 'undefined') {
        return;
    }

    currentAppearance = getStoredAppearance();
    applyTheme(currentAppearance);

    if (themeInitialized) {
        return;
    }

    themeInitialized = true;
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
    globalThis.addEventListener('storage', handleStorageChange);
}

export function useAppearance(): UseAppearanceReturn {
    const appearance: Appearance = useSyncExternalStore(
        subscribe,
        () => currentAppearance,
        () => 'light',
    );

    const systemPrefersDark: boolean = useSyncExternalStore(
        subscribe,
        prefersDark,
        () => false,
    );

    const resolvedAppearance: ResolvedAppearance =
        appearance === 'dark' || (appearance === 'system' && systemPrefersDark)
            ? 'dark'
            : 'light';

    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;

        saveAppearance(mode);

        applyTheme(mode);
        notify();
    };

    return { appearance, resolvedAppearance, updateAppearance } as const;
}
