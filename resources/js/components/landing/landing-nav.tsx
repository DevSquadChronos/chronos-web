import { Link, usePage } from '@inertiajs/react';
import { Menu, Server } from 'lucide-react';
import type { CSSProperties, MouseEvent } from 'react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    LanguageButtons,
    LanguageMenu,
} from '@/components/landing/nav/language-menu';
import { ICON_BUTTON_CLASSES } from '@/components/landing/nav/nav-styles';
import { scrollToAnchor } from '@/components/landing/nav/scroll-to-anchor';
import SectionNav, {
    SECTION_LINKS,
} from '@/components/landing/nav/section-nav';
import ThemeToggle from '@/components/landing/nav/theme-toggle';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import chronosMark from '@/images/chronos-mark.png';
import { cn } from '@/lib/utils';
import { home, login } from '@/routes';
import { index as docsIndex, show as docsPage } from '@/routes/docs/system';

const SHEET_LINK_CLASSES =
    'flex h-11 items-center rounded-xl px-3 text-base font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

/** The Chronos mark and wordmark, filled with the hero's wordmark gradient. */
function Wordmark() {
    return (
        <span className="lp-wordmark inline-flex items-center gap-2.5 text-[22px] leading-none font-extrabold tracking-[-0.03em]">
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
 * Below 1280px the section links, language and account actions move into a side sheet opened from the menu button.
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
                <LanguageMenu className="max-[1280px]:hidden" />
                <ThemeToggle />
                {isGuest ? (
                    <Link
                        href={login()}
                        className="lp-btn lp-btn-ghost max-[1280px]:hidden"
                    >
                        {t('Sign in')}
                    </Link>
                ) : (
                    <Link
                        href={home()}
                        className="lp-btn lp-btn-ghost max-[1280px]:hidden"
                    >
                        {t('Open Chronos')}
                    </Link>
                )}
                <a
                    href={docsPage.url('self-hosting-install')}
                    title={t('Self-host Chronos')}
                    className="lp-btn lp-btn-primary max-[560px]:hidden"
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
                            href={docsPage.url('self-hosting-install')}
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
