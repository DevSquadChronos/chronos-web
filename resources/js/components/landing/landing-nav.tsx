import { Link, router, usePage } from '@inertiajs/react';
import { Github, Languages, Menu } from 'lucide-react';
import type { MouseEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import BrandLockup from '@/components/landing/brand-lockup';
import {
    ELECTRIC_BUTTON_CLASSES,
    GHOST_ON_DARK_CLASSES,
} from '@/components/landing/hero/button-styles';
import { Button } from '@/components/ui/button';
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
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { cn } from '@/lib/utils';
import { home, login, register } from '@/routes';
import { index as docsIndex } from '@/routes/docs/system';
import { update as updateGuestLanguage } from '@/routes/guest-language';

type LandingNavProps = { readonly repositoryUrl: string | null };

type ChapterLink = { readonly id: string; readonly labelKey: string };

const CHAPTER_LINKS: readonly ChapterLink[] = [
    { id: 'ch-1', labelKey: 'Timer' },
    { id: 'ch-2', labelKey: 'Integrations' },
    { id: 'ch-4', labelKey: 'Team' },
    { id: 'ch-6', labelKey: 'Reports' },
    { id: 'ch-7', labelKey: 'AI' },
];

const SCROLLED_OFFSET = 8;

const NAV_LINK_CLASSES =
    'rounded-full px-3 py-1.5 text-[15px] font-medium text-[#C9CBD8] transition-colors hover:bg-white/[.08] hover:text-white focus-visible:shadow-[0_0_0_2px_var(--color-electric)] focus-visible:outline-none';

const SHEET_LINK_CLASSES =
    'flex h-11 items-center rounded-xl px-3 text-base font-semibold text-[#E7E3F0] transition-colors hover:bg-white/[.08] hover:text-white focus-visible:shadow-[0_0_0_2px_var(--color-electric)] focus-visible:outline-none';

function useIsScrolled(): boolean {
    const [isScrolled, setIsScrolled] = useState(false);

    useEffect(() => {
        const update = () =>
            setIsScrolled(globalThis.scrollY > SCROLLED_OFFSET);

        update();
        globalThis.addEventListener('scroll', update, { passive: true });

        return () => globalThis.removeEventListener('scroll', update);
    }, []);

    return isScrolled;
}

function useGuestLanguage() {
    const { locale, availableLocales } = usePage().props;
    const [isChanging, setIsChanging] = useState(false);

    const changeLanguage = (language: string) => {
        if (language === locale || isChanging) {
            return;
        }

        router.put(
            updateGuestLanguage.url(),
            { language },
            {
                preserveScroll: true,
                onStart: () => setIsChanging(true),
                onFinish: () => setIsChanging(false),
            },
        );
    };

    return { locale, availableLocales, isChanging, changeLanguage } as const;
}

function LanguageMenu() {
    const { t } = useTranslation();
    const { locale, availableLocales, isChanging, changeLanguage } =
        useGuestLanguage();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    disabled={isChanging}
                    className={cn(GHOST_ON_DARK_CLASSES, 'uppercase')}
                >
                    <Languages aria-hidden />
                    <span className="sr-only">{t('Change language')}: </span>
                    {locale}
                </Button>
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
        useGuestLanguage();

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-xs font-bold tracking-[.14em] text-[#A3A9BE] uppercase">
                {t('Language')}
            </legend>
            <div className="flex gap-1 rounded-xl bg-white/[.06] p-1">
                {availableLocales.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === locale}
                        disabled={isChanging}
                        onClick={() => changeLanguage(option.value)}
                        className={cn(
                            'flex-1 rounded-lg px-2 py-1.5 text-sm font-medium text-[#C9CBD8] transition-colors hover:text-white focus-visible:shadow-[0_0_0_2px_var(--color-electric)] focus-visible:outline-none disabled:opacity-60',
                            option.value === locale &&
                                'bg-white/[.15] font-semibold text-white',
                        )}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

function GitHubLink({
    repositoryUrl,
    className,
}: {
    readonly repositoryUrl: string;
    readonly className?: string;
}) {
    const { t } = useTranslation();

    return (
        <Button
            asChild
            variant="ghost"
            size="icon-sm"
            className={cn(GHOST_ON_DARK_CLASSES, className)}
        >
            <a
                href={repositoryUrl}
                target="_blank"
                rel="noopener"
                aria-label={t('Chronos on GitHub')}
            >
                <Github aria-hidden className="size-[18px]" />
            </a>
        </Button>
    );
}

/** Sticky top bar of the landing page: brand, chapter anchors, docs, language and account actions. */
export default function LandingNav({ repositoryUrl }: LandingNavProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const isGuest = !auth.user;
    const isScrolled = useIsScrolled();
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

        requestAnimationFrame(() => {
            document.getElementById(id)?.scrollIntoView({
                behavior: reducedMotion ? 'auto' : 'smooth',
            });
            globalThis.history.replaceState(null, '', `#${id}`);
        });
    };

    const accountActions = isGuest ? (
        <>
            <Button
                asChild
                variant="ghost"
                size="sm"
                className={cn(
                    GHOST_ON_DARK_CLASSES,
                    'hidden md:inline-flex lg:hidden xl:inline-flex',
                )}
            >
                <Link href={login()}>{t('Sign in')}</Link>
            </Button>
            <Button asChild size="sm" className={ELECTRIC_BUTTON_CLASSES}>
                <Link href={register()}>{t('Create account')}</Link>
            </Button>
        </>
    ) : (
        <Button asChild size="sm" className={ELECTRIC_BUTTON_CLASSES}>
            <Link href={home()}>{t('Open Chronos')}</Link>
        </Button>
    );

    return (
        <header
            className={cn(
                'sticky top-0 z-50 h-16 text-white transition-[background-color,box-shadow] duration-200',
                isScrolled
                    ? 'bg-[rgba(11,15,34,.86)] shadow-[0_1px_0_rgba(212,196,234,.12)] backdrop-blur-md backdrop-saturate-150'
                    : 'bg-transparent',
            )}
        >
            <div className="mx-auto flex h-full max-w-[1280px] items-center gap-6 px-4 sm:px-8 xl:gap-10">
                <a
                    href="#top"
                    className="rounded-lg focus-visible:shadow-[0_0_0_2px_var(--color-electric)] focus-visible:outline-none"
                >
                    <BrandLockup size="sm" />
                </a>

                <nav
                    aria-label={t('Sections')}
                    className="hidden items-center gap-1 lg:flex"
                >
                    {CHAPTER_LINKS.map((chapter) => (
                        <a
                            key={chapter.id}
                            href={`#${chapter.id}`}
                            className={NAV_LINK_CLASSES}
                        >
                            {t(chapter.labelKey)}
                        </a>
                    ))}
                </nav>

                <div className="ml-auto flex items-center gap-1.5 sm:gap-2">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className={cn(
                            GHOST_ON_DARK_CLASSES,
                            'hidden md:inline-flex lg:hidden xl:inline-flex',
                        )}
                    >
                        <Link href={docsIndex()}>{t('Documentation')}</Link>
                    </Button>
                    {repositoryUrl && (
                        <GitHubLink
                            repositoryUrl={repositoryUrl}
                            className="hidden md:inline-flex"
                        />
                    )}
                    {isGuest && (
                        <div className="hidden md:block">
                            <LanguageMenu />
                        </div>
                    )}
                    {accountActions}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={t('Open menu')}
                        aria-expanded={isMenuOpen}
                        onClick={() => setIsMenuOpen(true)}
                        className={cn(GHOST_ON_DARK_CLASSES, 'xl:hidden')}
                    >
                        <Menu aria-hidden className="size-5" />
                    </Button>
                </div>
            </div>

            <Sheet open={isMenuOpen} onOpenChange={setIsMenuOpen}>
                <SheetContent
                    side="right"
                    aria-describedby={undefined}
                    onCloseAutoFocus={scrollToPendingAnchor}
                    className="w-[300px] gap-6 overflow-y-auto border-[rgba(212,196,234,.14)] bg-oxford p-5 text-[#E7E3F0] dark:bg-oxford dark:text-[#E7E3F0]"
                >
                    <SheetHeader className="p-0">
                        <SheetTitle className="text-white">
                            <BrandLockup size="sm" />
                        </SheetTitle>
                    </SheetHeader>

                    <nav
                        aria-label={t('Sections')}
                        className="flex flex-col gap-0.5"
                    >
                        {CHAPTER_LINKS.map((chapter) => (
                            <a
                                key={chapter.id}
                                href={`#${chapter.id}`}
                                onClick={(event) =>
                                    openFromMenu(event, chapter.id)
                                }
                                className={SHEET_LINK_CLASSES}
                            >
                                {t(chapter.labelKey)}
                            </a>
                        ))}
                    </nav>

                    <div className="flex flex-col gap-0.5 border-t border-[rgba(212,196,234,.14)] pt-4">
                        <Link href={docsIndex()} className={SHEET_LINK_CLASSES}>
                            {t('Documentation')}
                        </Link>
                        {repositoryUrl && (
                            <a
                                href={repositoryUrl}
                                target="_blank"
                                rel="noopener"
                                className={cn(SHEET_LINK_CLASSES, 'gap-2.5')}
                            >
                                <Github aria-hidden className="size-[18px]" />
                                {t('GitHub')}
                            </a>
                        )}
                        {isGuest && (
                            <Link href={login()} className={SHEET_LINK_CLASSES}>
                                {t('Sign in')}
                            </Link>
                        )}
                    </div>

                    {isGuest && <LanguageButtons />}
                </SheetContent>
            </Sheet>
        </header>
    );
}
