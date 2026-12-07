import { Monitor, Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { nextAppearance, useAppearance } from '@/hooks/use-appearance';
import chronosMark from '@/images/chronos-mark.png';

type AuthSplitLayoutProps = {
    readonly children?: ReactNode;
    readonly titleKey?: string;
    readonly descriptionKey?: string;
    readonly eyebrowKey?: string;
};

export default function AuthSplitLayout({
    children,
    titleKey,
    descriptionKey,
    eyebrowKey,
}: Readonly<AuthSplitLayoutProps>) {
    const { t } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();
    const titleId = useId();
    const markMask = `url(${chronosMark}) center / contain no-repeat`;
    const title = titleKey ? t(titleKey) : '';
    const description = descriptionKey ? t(descriptionKey) : '';
    const eyebrow = eyebrowKey ? t(eyebrowKey) : '';

    return (
        <main className="relative isolate grid min-h-screen place-items-center overflow-hidden bg-[linear-gradient(180deg,var(--color-background)_0%,#DCD0EE_100%)] px-4 pt-16 pb-8 font-sans text-sm leading-normal text-foreground tabular-nums antialiased min-[900px]:px-8 min-[900px]:py-[72px] dark:bg-[radial-gradient(70%_60%_at_100%_0%,rgba(95,32,135,.35),transparent_70%),linear-gradient(180deg,#120B2C,#0B0F22)]">
            <div
                aria-hidden
                className="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(to_right,rgba(95,32,135,.07)_1px,transparent_1px),linear-gradient(to_bottom,rgba(95,32,135,.07)_1px,transparent_1px)] [mask-image:linear-gradient(180deg,#000_0%,transparent_30%)] bg-size-[86px_86px] dark:bg-[linear-gradient(to_right,rgba(212,196,234,.06)_1px,transparent_1px),linear-gradient(to_bottom,rgba(212,196,234,.06)_1px,transparent_1px)]"
            />

            <button
                type="button"
                onClick={() => updateAppearance(nextAppearance(appearance))}
                className="absolute top-5 right-5 z-10 flex h-8 items-center gap-2 rounded-full px-3.5 text-[13px] font-semibold text-body transition-colors hover:bg-card hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                {/* Each span is shown from html[data-appearance], set before first paint, so SSR markup never shows the wrong one. The label is the mode the next click switches to. */}
                <span className="hidden items-center gap-2 [html[data-appearance=light]_&]:flex">
                    <Moon className="size-4" />
                    {t('Dark mode')}
                </span>
                <span className="hidden items-center gap-2 [html[data-appearance=dark]_&]:flex">
                    <Monitor className="size-4" />
                    {t('System mode')}
                </span>
                <span className="hidden items-center gap-2 [html[data-appearance=system]_&]:flex">
                    <Sun className="size-4" />
                    {t('Light mode')}
                </span>
            </button>

            <div className="relative grid w-full max-w-[1126px] grid-cols-1 overflow-hidden rounded-[20px] border border-border bg-card shadow-[0_32px_64px_-32px_rgba(42,11,110,.35)] min-[900px]:min-h-[690px] min-[900px]:grid-cols-[minmax(0,460fr)_minmax(0,666fr)] dark:border-[rgba(212,196,234,.14)] dark:bg-[rgba(17,26,46,.72)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6)] dark:backdrop-blur-[18px]">
                <aside className="relative isolate flex flex-col gap-10 overflow-hidden bg-[radial-gradient(120%_60%_at_0%_0%,rgba(122,52,173,.55),transparent_60%),radial-gradient(90%_50%_at_100%_100%,rgba(42,11,110,.7),transparent_70%),linear-gradient(180deg,#140B2E_0%,var(--color-oxford)_55%)] p-7 text-[#E7E3F0] min-[900px]:gap-0 min-[900px]:px-[42px] min-[900px]:pt-[42px] min-[900px]:pb-10">
                    <div
                        aria-hidden
                        className="pointer-events-none absolute top-[58%] -right-[40%] -left-[40%] -z-10 h-[420px] -rotate-12 rounded-[50%] border-t border-[rgba(212,196,234,.12)] bg-[linear-gradient(180deg,rgba(95,32,135,.2),transparent_60%)]"
                    />

                    <span
                        role="img"
                        aria-label="Chronos"
                        className="flex items-center gap-3 whitespace-nowrap perspective-[260px]"
                    >
                        <span
                            className="block aspect-[1024/982] w-11 flex-none bg-[linear-gradient(110deg,#C9C9D0_0%,#F7F7F9_20%,#9D9DA7_38%,#E9E9ED_46%,#FFFFFF_50%,#B3B3BC_58%,#EDEDF0_80%,#BDBDC5_100%)] bg-size-[260%_100%] motion-safe:animate-[var(--animate-sheen),var(--animate-orbit)]"
                            style={{ mask: markMask, WebkitMask: markMask }}
                        />
                        <span className="bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text text-[26px] leading-none font-extrabold tracking-[-.035em] text-transparent">
                            Chronos
                        </span>
                    </span>

                    <div className="flex flex-col gap-[18px] min-[900px]:my-auto">
                        <h2 className="text-[34px] leading-[1.08] font-extrabold tracking-[-.035em] text-balance text-white min-[900px]:text-[46px]">
                            {t('Every hour, accounted for.')}
                        </h2>
                        <span
                            aria-hidden
                            className="h-0.5 w-14 bg-electric shadow-[0_0_12px_rgba(83,244,255,.7)]"
                        />
                        <p className="max-w-[34ch] text-[17px] leading-[1.6] text-pretty text-[#D9D4E6]">
                            {t(
                                'Chronos turns tracked time into clarity — for you and your whole team.',
                            )}
                        </p>
                    </div>

                    <div className="border-t border-[rgba(212,196,234,.14)] pt-6 text-[13px] text-[#B8BCCB]">
                        {t('Built for teams like DevSquad')}
                    </div>
                </aside>

                <section
                    aria-labelledby={titleId}
                    className="grid place-items-center px-6 pt-9 pb-10 min-[900px]:px-12 min-[900px]:py-14"
                >
                    <div className="flex w-full max-w-[432px] flex-col">
                        {eyebrow && (
                            <span className="text-[11px] font-bold tracking-[.14em] text-brand uppercase">
                                {eyebrow}
                            </span>
                        )}
                        <h1
                            id={titleId}
                            className="mt-1.5 mb-1 text-[30px] leading-[1.15] font-extrabold tracking-[-.025em] text-foreground"
                        >
                            {title}
                        </h1>
                        <p className="text-body">{description}</p>

                        <div className="mt-8">{children}</div>
                    </div>
                </section>
            </div>
        </main>
    );
}
