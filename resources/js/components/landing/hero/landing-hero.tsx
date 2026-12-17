import { Laptop, Server } from 'lucide-react';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import MenuBar from '@/components/landing/hero/menu-bar';
import TrayDemo from '@/components/landing/hero/tray-demo';
import LandingNav from '@/components/landing/landing-nav';
import { useNow } from '@/hooks/use-ticker';
import { show as docsPage } from '@/routes/docs/system';

type LandingHeroProps = {
    readonly desktopDownloadUrl: string | null;
};

/**
 * The top of the page over the login page's grid: a macOS menu bar with the demo timer, the nav,
 * the headline with its calls to action, and the working tray popup.
 */
export default function LandingHero({ desktopDownloadUrl }: LandingHeroProps) {
    const { t } = useTranslation();
    const searchRef = useRef<HTMLInputElement>(null);
    const now = useNow(60_000);

    return (
        <header id="top" className="lp-hero lp-gridded">
            <MenuBar searchRef={searchRef} now={now} />

            <div className="lp-wrap">
                <LandingNav />
            </div>

            <div className="lp-wrap lp-hero-body">
                <div className="grid grid-cols-[minmax(0,7fr)_minmax(0,5fr)] items-start gap-[clamp(28px,5vw,72px)] pt-[clamp(28px,6vw,72px)] pb-[clamp(56px,8vw,104px)] max-[900px]:grid-cols-[minmax(0,1fr)]">
                    <div className="@container flex min-w-0 flex-col gap-7">
                        <p className="inline-flex items-center gap-2.5 text-[15px] font-semibold text-(--lp-hero-ink-2)">
                            <span
                                aria-hidden
                                className="size-2 flex-none rounded-full bg-(--lp-live)"
                            />
                            {t(
                                'Source-available under the Apache License 2.0 with the Commons Clause, by DevSquad',
                            )}
                        </p>
                        <h1 className="lp-hero-title">
                            {t('Every hour, accounted for.')}
                        </h1>
                        <p className="lp-lede">
                            {t(
                                "Start a timer from the macOS menu bar, give each task a timebox, and see the whole team's hours in the web app. You run Chronos on your own server, and the code is public to read.",
                            )}
                        </p>
                        <div className="flex flex-wrap gap-3">
                            <a
                                href={docsPage.url('self-hosting-install')}
                                className="lp-btn lp-btn-primary"
                            >
                                <Server aria-hidden />
                                {t('Self-host Chronos')}
                            </a>
                            {desktopDownloadUrl && (
                                <a
                                    href={desktopDownloadUrl}
                                    className="lp-btn lp-btn-ghost"
                                >
                                    <Laptop aria-hidden />
                                    {t('Download for macOS')}
                                </a>
                            )}
                        </div>
                        <p className="max-w-[52ch] text-sm text-(--lp-hero-ink-2)">
                            {t(
                                'The desktop app is for macOS (universal) and connects to your Chronos server. The web app runs on that server and works in any browser.',
                            )}
                        </p>
                    </div>

                    <TrayDemo searchRef={searchRef} now={now} />
                </div>
            </div>
        </header>
    );
}
