import { Link, router, usePage } from '@inertiajs/react';
import { Languages, Menu, Moon, Server, Sun } from 'lucide-react';
import type { CSSProperties, MouseEvent } from 'react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import type { LandingSectionId } from '@/components/landing/sections/sections';
import { useActiveChapterId } from '@/components/landing/workday/workday-context';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useAppearance } from '@/hooks/use-appearance';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import chronosMark from '@/images/chronos-mark.png';
import { cn } from '@/lib/utils';
import { home, login } from '@/routes';
import { index as docsIndex } from '@/routes/docs/system';
import { change as changeLanguageRoute } from '@/routes/language';

export const SELF_HOSTING_DOCS_URL = '/docs/self-hosting-install';

type SectionLink = {
    readonly id: LandingSectionId;
    readonly labelKey: string;
    /** Sections that keep this link highlighted while they are being read. */
    readonly covers: readonly LandingSectionId[];
};

const SECTION_LINKS: readonly SectionLink[] = [
    { id: 'hour', labelKey: 'How it records', covers: ['hour'] },
    { id: 'seats', labelKey: 'For teams', covers: ['seats', 'team'] },
    { id: 'integrations', labelKey: 'Integrations', covers: ['integrations'] },
    { id: 'source', labelKey: 'Self-hosting', covers: ['trust', 'source'] },
];

const NAV_LINK_CLASSES =
    'relative z-10 rounded-full px-3 py-1.5 text-[15px] whitespace-nowrap font-semibold text-(--lp-hero-ink-2) no-underline transition-colors duration-300 hover:text-(--lp-hero-ink) aria-[current=location]:text-(--lp-hero-ink)';

const ICON_BUTTON_CLASSES =
    'inline-grid size-10 flex-none cursor-pointer place-items-center rounded-full border border-(--lp-hero-line) bg-transparent text-(--lp-hero-ink) transition-colors hover:border-(--lp-hero-ink-2) disabled:opacity-60';

const SHEET_LINK_CLASSES =
    'flex h-11 items-center rounded-xl px-3 text-base font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const easeInOutCubic = (progress: number) =>
    progress < 0.5 ? 4 * progress ** 3 : 1 - (-2 * progress + 2) ** 3 / 2;

let cancelRunningScroll: (() => void) | null = null;

/**
 * Scrolls to an in-page anchor with an ease-in-out glide whose length grows with the distance
 * (600 to 1200ms), honouring the target's `scroll-margin-top`. The destination is re-read every frame,
 * because sections above can change height while they animate in. Jumps straight there under reduced
 * motion, stops as soon as the visitor scrolls, and keeps the hash in the URL.
 */
function scrollToAnchor(id: string, reducedMotion: boolean): void {
    const target = document.getElementById(id);

    globalThis.history.replaceState(null, '', `#${id}`);

    if (!target) {
        return;
    }

    cancelRunningScroll?.();

    const margin = parseFloat(getComputedStyle(target).scrollMarginTop) || 0;
    const from = globalThis.scrollY;
    const destination = () =>
        Math.min(
            document.documentElement.scrollHeight - globalThis.innerHeight,
            Math.max(
                0,
                target.getBoundingClientRect().top +
                    globalThis.scrollY -
                    margin,
            ),
        );
    const distance = destination() - from;

    if (reducedMotion || Math.abs(distance) < 2) {
        globalThis.scrollTo({ top: destination(), behavior: 'instant' });

        return;
    }

    const duration = Math.min(
        1200,
        Math.max(600, 450 + Math.abs(distance) * 0.12),
    );
    const startedAt = performance.now();
    let frame = 0;

    const stop = () => {
        cancelAnimationFrame(frame);
        globalThis.removeEventListener('wheel', stop);
        globalThis.removeEventListener('touchstart', stop);
        globalThis.removeEventListener('keydown', stop);
        cancelRunningScroll = null;
    };

    const step = (now: number) => {
        const progress = Math.min(1, (now - startedAt) / duration);

        globalThis.scrollTo({
            top: from + (destination() - from) * easeInOutCubic(progress),
            behavior: 'instant',
        });

        if (progress < 1) {
            frame = requestAnimationFrame(step);
        } else {
            stop();
        }
    };

    globalThis.addEventListener('wheel', stop, { passive: true });
    globalThis.addEventListener('touchstart', stop, { passive: true });
    globalThis.addEventListener('keydown', stop);
    cancelRunningScroll = stop;
    frame = requestAnimationFrame(step);
}

type IndicatorBox = { left: number; width: number };

/**
 * Section links with a pill that glides to the hovered link, and otherwise rests on the
 * section being read, underlined. Clicking a link scrolls there smoothly.
 */
function SectionNav({ reducedMotion }: { readonly reducedMotion: boolean }) {
    const { t } = useTranslation();
    const activeSectionId = useActiveChapterId();
    const links = useRef(new Map<string, HTMLAnchorElement>());
    const [hoveredId, setHoveredId] = useState<string | null>(null);
    const [box, setBox] = useState<IndicatorBox | null>(null);
    const currentId =
        SECTION_LINKS.find((link) =>
            link.covers.some((id) => id === activeSectionId),
        )?.id ?? null;
    const targetId = hoveredId ?? currentId;

    const measure = useCallback(() => {
        const link = targetId ? links.current.get(targetId) : undefined;

        setBox((previous) =>
            link
                ? { left: link.offsetLeft, width: link.offsetWidth }
                : previous,
        );
    }, [targetId]);

    useLayoutEffect(measure, [measure]);

    useEffect(() => {
        globalThis.addEventListener('resize', measure);

        return () => globalThis.removeEventListener('resize', measure);
    }, [measure]);

    return (
        <div
            onMouseLeave={() => setHoveredId(null)}
            className="relative hidden items-center gap-1 min-[1100px]:flex"
        >
            <span
                aria-hidden
                className={cn(
                    'pointer-events-none absolute top-1/2 left-0 h-8 -translate-y-1/2 rounded-full bg-(--lp-tray-soft-2) transition-[transform,width,opacity] duration-300 ease-[cubic-bezier(.2,.8,.2,1)] motion-reduce:transition-none',
                    targetId && box ? 'opacity-100' : 'opacity-0',
                )}
                style={{
                    width: box?.width ?? 0,
                    transform: `translateX(${box?.left ?? 0}px)`,
                }}
            />
            {SECTION_LINKS.map((link) => (
                <a
                    key={link.id}
                    ref={(element) => {
                        if (element) {
                            links.current.set(link.id, element);
                        } else {
                            links.current.delete(link.id);
                        }
                    }}
                    href={`#${link.id}`}
                    aria-current={
                        currentId === link.id ? 'location' : undefined
                    }
                    onMouseEnter={() => setHoveredId(link.id)}
                    onFocus={() => setHoveredId(link.id)}
                    onBlur={() => setHoveredId(null)}
                    onClick={(event) => {
                        event.preventDefault();
                        scrollToAnchor(link.id, reducedMotion);
                    }}
                    className={NAV_LINK_CLASSES}
                >
                    {t(link.labelKey)}
                </a>
            ))}
            <Link
                href={docsIndex()}
                onMouseEnter={() => setHoveredId(null)}
                className={NAV_LINK_CLASSES}
            >
                {t('Docs')}
            </Link>
            <span
                aria-hidden
                className={cn(
                    'pointer-events-none absolute -bottom-2 left-0 h-0.5 rounded-full bg-(--lp-live) transition-[transform,width,opacity] duration-500 ease-[cubic-bezier(.2,.8,.2,1)] motion-reduce:transition-none',
                    currentId && !hoveredId && box
                        ? 'opacity-100'
                        : 'opacity-0',
                )}
                style={{
                    width: Math.max(0, (box?.width ?? 0) - 24),
                    transform: `translateX(${(box?.left ?? 0) + 12}px)`,
                }}
            />
        </div>
    );
}

/** Switches the page language; a failed switch shows a toast and the page stays as it is, instead of opening the error page. */
function useLanguageSwitch() {
    const { t } = useTranslation();
    const { locale, availableLocales } = usePage().props;
    const [isChanging, setIsChanging] = useState(false);

    const changeLanguage = (language: string) => {
        if (language === locale || isChanging) {
            return;
        }

        const fail = () => {
            toast.error(t("Couldn't change the language. Try again."));

            return false;
        };

        router.put(
            changeLanguageRoute.url(),
            { language },
            {
                preserveScroll: true,
                onStart: () => setIsChanging(true),
                onError: (errors) => {
                    toast.error(errors.language);
                },
                onHttpException: fail,
                onNetworkError: fail,
                onFinish: () => setIsChanging(false),
            },
        );
    };

    return { locale, availableLocales, isChanging, changeLanguage } as const;
}

function LanguageMenu({ className }: { readonly className?: string }) {
    const { t } = useTranslation();
    const { locale, availableLocales, isChanging, changeLanguage } =
        useLanguageSwitch();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    disabled={isChanging}
                    className={cn(
                        ICON_BUTTON_CLASSES,
                        'inline-flex h-10 w-auto items-center justify-center gap-1.5 px-3 text-sm leading-none font-bold whitespace-nowrap uppercase',
                        className,
                    )}
                >
                    <Languages aria-hidden className="size-[18px]" />
                    <span className="sr-only">{t('Change language')}: </span>
                    {locale}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={8}
                className="min-w-40"
            >
                <DropdownMenuLabel className="text-xs text-muted-foreground">
                    {t('Language')}
                </DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={locale}
                    onValueChange={changeLanguage}
                >
                    {availableLocales.map((option) => (
                        <DropdownMenuRadioItem
                            key={option.value}
                            value={option.value}
                        >
                            {option.label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function LanguageButtons() {
    const { t } = useTranslation();
    const { locale, availableLocales, isChanging, changeLanguage } =
        useLanguageSwitch();

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-xs font-bold tracking-[.14em] text-muted-foreground uppercase">
                {t('Language')}
            </legend>
            <div className="flex gap-1 rounded-xl bg-muted p-1">
                {availableLocales.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === locale}
                        disabled={isChanging}
                        onClick={() => changeLanguage(option.value)}
                        className={cn(
                            'flex-1 cursor-pointer rounded-lg px-2 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60',
                            option.value === locale &&
                                'bg-background font-semibold text-foreground shadow-sm',
                        )}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

function ThemeToggle() {
    const { t } = useTranslation();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <button
            type="button"
            aria-label={
                isDark ? t('Switch to light theme') : t('Switch to dark theme')
            }
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
            className={ICON_BUTTON_CLASSES}
        >
            {isDark ? (
                <Sun aria-hidden className="size-[18px]" />
            ) : (
                <Moon aria-hidden className="size-[18px]" />
            )}
        </button>
    );
}

/** The Chronos mark and wordmark, filled with the hero's wordmark gradient. */
export function Wordmark({ className }: { readonly className?: string }) {
    return (
        <span
            className={cn(
                'lp-wordmark inline-flex items-center gap-2.5 text-[22px] leading-none font-extrabold tracking-[-0.03em]',
                className,
            )}
        >
            <span
                aria-hidden
                className="lp-mark text-[30px]"
                style={
                    {
                        '--lp-mark-image': `url(${chronosMark})`,
                    } as CSSProperties
                }
            />
            <span className="lp-wordmark-text">Chronos</span>
        </span>
    );
}

/**
 * The hero's top bar: wordmark, section anchors, docs, language, theme and account actions.
 * Below 1100px the section links, and below 1280px the language and account actions, move into a side sheet.
 */
export default function LandingNav() {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const isGuest = !auth.user;
    const reducedMotion = useReducedMotion();
    const [isMenuOpen, setIsMenuOpen] = useState(false);
    const pendingAnchor = useRef<string | null>(null);

    const openFromMenu = (event: MouseEvent<HTMLAnchorElement>, id: string) => {
        event.preventDefault();
        pendingAnchor.current = id;
        setIsMenuOpen(false);
    };

    const scrollToPendingAnchor = (event: Event) => {
        const id = pendingAnchor.current;

        if (id === null) {
            return;
        }

        event.preventDefault();
        pendingAnchor.current = null;

        requestAnimationFrame(() => scrollToAnchor(id, reducedMotion));
    };

    return (
        <nav
            aria-label={t('Primary')}
            className="lp-nav flex items-center justify-between gap-4 py-[18px]"
        >
            <a
                href="#top"
                aria-label={t('Chronos home')}
                onClick={(event) => {
                    event.preventDefault();
                    scrollToAnchor('top', reducedMotion);
                }}
                className="rounded-lg no-underline"
            >
                <Wordmark />
            </a>

            <SectionNav reducedMotion={reducedMotion} />

            <div className="flex items-center gap-2.5">
                <LanguageMenu className="max-[560px]:hidden min-[1100px]:max-[1280px]:hidden" />
                <ThemeToggle />
                {isGuest ? (
                    <Link
                        href={login()}
                        className="lp-btn lp-btn-ghost lp-nav-account"
                    >
                        {t('Sign in')}
                    </Link>
                ) : (
                    <Link
                        href={home()}
                        className="lp-btn lp-btn-ghost lp-nav-account"
                    >
                        {t('Open Chronos')}
                    </Link>
                )}
                <a
                    href={SELF_HOSTING_DOCS_URL}
                    title={t('Self-host Chronos')}
                    className="lp-btn lp-btn-primary lp-nav-primary"
                >
                    {t('Self-host')}
                </a>
                <button
                    type="button"
                    aria-label={t('Open menu')}
                    aria-expanded={isMenuOpen}
                    onClick={() => setIsMenuOpen(true)}
                    className={cn(ICON_BUTTON_CLASSES, 'min-[1280px]:hidden')}
                >
                    <Menu aria-hidden className="size-5" />
                </button>
            </div>

            <Sheet open={isMenuOpen} onOpenChange={setIsMenuOpen}>
                <SheetContent
                    side="right"
                    aria-describedby={undefined}
                    onCloseAutoFocus={scrollToPendingAnchor}
                    className="w-[300px] gap-6 overflow-y-auto p-5"
                >
                    <SheetHeader className="p-0">
                        <SheetTitle className="text-foreground">
                            Chronos
                        </SheetTitle>
                    </SheetHeader>

                    <div className="flex flex-col gap-0.5">
                        {SECTION_LINKS.map((link) => (
                            <a
                                key={link.id}
                                href={`#${link.id}`}
                                onClick={(event) =>
                                    openFromMenu(event, link.id)
                                }
                                className={SHEET_LINK_CLASSES}
                            >
                                {t(link.labelKey)}
                            </a>
                        ))}
                        <Link href={docsIndex()} className={SHEET_LINK_CLASSES}>
                            {t('Docs')}
                        </Link>
                    </div>

                    <div className="flex flex-col gap-0.5 border-t pt-4">
                        {isGuest ? (
                            <Link href={login()} className={SHEET_LINK_CLASSES}>
                                {t('Sign in')}
                            </Link>
                        ) : (
                            <Link href={home()} className={SHEET_LINK_CLASSES}>
                                {t('Open Chronos')}
                            </Link>
                        )}
                        <a
                            href={SELF_HOSTING_DOCS_URL}
                            className={cn(SHEET_LINK_CLASSES, 'gap-2.5')}
                        >
                            <Server aria-hidden className="size-[18px]" />
                            {t('Self-host Chronos')}
                        </a>
                    </div>

                    <LanguageButtons />
                </SheetContent>
            </Sheet>
        </nav>
    );
}
