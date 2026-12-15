import { Link } from '@inertiajs/react';
import { ArrowRight, Download } from 'lucide-react';
import { Fragment } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ELECTRIC_BUTTON_CLASSES,
    OUTLINE_ON_DARK_CLASSES,
} from '@/components/landing/hero/button-styles';
import DashboardMock from '@/components/landing/hero/dashboard-mock';
import HeroTimelineCard from '@/components/landing/hero/hero-timeline-card';
import HeroTimerCard from '@/components/landing/hero/hero-timer-card';
import SignInMock from '@/components/landing/hero/sign-in-mock';
import MockFrame from '@/components/landing/mock-frame';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { register } from '@/routes';

type HeroSectionProps = { readonly desktopDownloadUrl: string | null };

const DASHBOARD_ADDRESS = 'chronos.app/acme-studio/dashboard';

/** Seconds between the first and last word starting to rise. */
const RISE_STAGGER = 0.62;
const RISE_DELAY = 0.2;

const ENTER_CLASSES =
    'motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-bottom-6 motion-safe:duration-700 motion-safe:[--tw-animation-fill-mode:both]';

const FLOATING_CARD_CLASSES =
    'absolute z-20 hidden transition-[rotate,scale] duration-300 ease-out hover:z-30 hover:scale-105 hover:rotate-0 lg:block';

function RisingHeadline({ text }: { readonly text: string }) {
    const words = text.split(/\s+/).filter(Boolean);
    const step = words.length > 1 ? RISE_STAGGER / (words.length - 1) : 0;
    const accentFrom = words.findIndex((word) => word.endsWith(',')) + 1;

    return words.map((word, position) => (
        <Fragment key={`${word}-${position}`}>
            {position > 0 && ' '}
            <span
                className={cn(
                    'landing-rise-word',
                    accentFrom > 0 &&
                        position >= accentFrom &&
                        'bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text pb-[.08em] text-transparent',
                )}
                style={{ animationDelay: `${RISE_DELAY + position * step}s` }}
            >
                {word}
            </span>
        </Fragment>
    ));
}

export default function HeroSection({ desktopDownloadUrl }: HeroSectionProps) {
    const { t } = useTranslation();

    return (
        <section
            id="top"
            aria-labelledby="hero-title"
            className="relative isolate -mt-16 overflow-hidden bg-[radial-gradient(60%_50%_at_10%_20%,rgba(122,52,173,.55),transparent_70%),radial-gradient(50%_45%_at_90%_70%,rgba(42,11,110,.85),transparent_70%),radial-gradient(30%_25%_at_50%_100%,rgba(83,244,255,.12),transparent_70%),linear-gradient(180deg,#140B2E_0%,var(--color-oxford)_70%)] pt-[calc(4rem+56px)] pb-20 text-white lg:pt-[calc(4rem+88px)] lg:pb-28"
        >
            <div
                aria-hidden
                className="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(to_right,rgba(212,196,234,.06)_1px,transparent_1px),linear-gradient(to_bottom,rgba(212,196,234,.06)_1px,transparent_1px)] mask-[linear-gradient(180deg,#000,transparent_70%)] bg-size-[86px_86px]"
            />
            <div
                aria-hidden
                className="pointer-events-none absolute top-[52%] -right-[30%] -left-[30%] -z-10 h-[640px] rounded-[50%] border-t border-[rgba(212,196,234,.16)] bg-[linear-gradient(180deg,rgba(95,32,135,.22),transparent_50%)]"
            />

            <div className="mx-auto flex max-w-[1280px] flex-col items-center px-4 text-center sm:px-8">
                <p className="text-xs font-bold tracking-[.14em] text-electric uppercase">
                    {t('Open-source time tracking for teams')}
                </p>
                <h1
                    id="hero-title"
                    className="mt-4 max-w-[14ch] text-[42px] leading-[1.04] font-extrabold tracking-[-.045em] text-balance text-white sm:text-[60px] lg:text-[76px]"
                >
                    <RisingHeadline text={t('Every hour, accounted for.')} />
                </h1>
                <p className="mt-6 max-w-[38em] text-base leading-7 text-pretty text-[#C9CBD8] sm:text-lg sm:leading-8">
                    {t(
                        'Start a timer from the menu bar on your Mac. Chronos records the apps you use, notices when you are in a meeting, and gives managers reports and alerts for the whole team.',
                    )}
                </p>

                <div className="mt-9 flex flex-wrap justify-center gap-3">
                    <Button
                        asChild
                        size="lg"
                        className={cn(ELECTRIC_BUTTON_CLASSES, 'h-12 px-6')}
                    >
                        <Link href={register()}>
                            {t('Create account')}
                            <ArrowRight aria-hidden />
                        </Link>
                    </Button>
                    <Button
                        asChild
                        size="lg"
                        variant="outline"
                        className={cn(OUTLINE_ON_DARK_CLASSES, 'h-12 px-6')}
                    >
                        <a href="#day">
                            <span
                                aria-hidden
                                className="size-2 rounded-full bg-electric shadow-[0_0_8px_rgba(83,244,255,.8)]"
                            />
                            {t('See a workday')}
                        </a>
                    </Button>
                    {desktopDownloadUrl && (
                        <Button
                            asChild
                            size="lg"
                            variant="outline"
                            className={cn(OUTLINE_ON_DARK_CLASSES, 'h-12 px-6')}
                        >
                            <a href={desktopDownloadUrl}>
                                <Download aria-hidden />
                                {t('Download for macOS')}
                            </a>
                        </Button>
                    )}
                </div>
                <p className="mt-4 text-sm text-[#A3A9BE]">
                    {t('Open source · Web and macOS')}
                </p>

                <div className="relative mt-14 w-full max-w-[1180px] lg:mt-16 lg:min-h-[470px] xl:min-h-[520px]">
                    <div
                        className={cn(
                            'relative z-10 mx-auto w-full rounded-[22px] border border-[rgba(212,196,234,.18)] bg-[rgba(17,26,46,.8)] p-1.5 shadow-[0_40px_90px_-30px_rgba(0,0,0,.7),0_0_0_1px_rgba(83,244,255,.06)] lg:w-[640px] xl:w-[760px]',
                            ENTER_CLASSES,
                            'motion-safe:[--tw-animation-delay:.35s]',
                        )}
                    >
                        <MockFrame
                            designWidth={1440}
                            designHeight={900}
                            chrome="browser"
                            chromeLabel={DASHBOARD_ADDRESS}
                            description={t(
                                'The Chronos personal dashboard with time tracked, a timeline of the day and top projects',
                            )}
                            className="rounded-2xl"
                        >
                            <DashboardMock />
                        </MockFrame>
                    </div>

                    <div
                        className={cn(
                            FLOATING_CARD_CLASSES,
                            'top-14 left-0 w-[260px] -rotate-[5deg] rounded-2xl border border-[rgba(212,196,234,.18)] bg-[rgba(17,26,46,.86)] p-2 shadow-[0_30px_60px_-24px_rgba(0,0,0,.7)] backdrop-blur-[14px] xl:w-[300px]',
                            ENTER_CLASSES,
                            'motion-safe:[--tw-animation-delay:.6s]',
                        )}
                    >
                        <SignInMock />
                    </div>

                    <div
                        className={cn(
                            FLOATING_CARD_CLASSES,
                            'top-6 right-0 w-[260px] rotate-[5deg] xl:w-[280px]',
                        )}
                    >
                        <HeroTimerCard
                            className={cn(
                                ENTER_CLASSES,
                                'motion-safe:[--tw-animation-delay:.75s]',
                            )}
                        />
                    </div>

                    <div
                        className={cn(
                            FLOATING_CARD_CLASSES,
                            'top-[300px] right-4 w-[280px] -rotate-[4deg] xl:top-[340px] xl:right-9 xl:w-[300px]',
                        )}
                    >
                        <HeroTimelineCard
                            className={cn(
                                ENTER_CLASSES,
                                'motion-safe:[--tw-animation-delay:.9s]',
                            )}
                        />
                    </div>
                </div>
            </div>
        </section>
    );
}
