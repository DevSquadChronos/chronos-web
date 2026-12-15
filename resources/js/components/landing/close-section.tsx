import { Link } from '@inertiajs/react';
import { BookOpen, Github, UserPlus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    ELECTRIC_BUTTON_CLASSES,
    OUTLINE_ON_DARK_CLASSES,
} from '@/components/landing/hero/button-styles';
import { CLOCK_FORMAT } from '@/components/landing/workday/time';
import { Button } from '@/components/ui/button';
import { useNow } from '@/hooks/use-ticker';
import { useFormat } from '@/lib/format';
import { register } from '@/routes';
import { index as docsIndex } from '@/routes/docs/system';

type CloseSectionProps = { readonly repositoryUrl: string | null };

const LICENSE_NAME = 'Apache 2.0';

/** Closing call to action over the night photo; its centre is 21:30 on the workday scroll. */
export default function CloseSection({ repositoryUrl }: CloseSectionProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const now = useNow(15000);

    return (
        <section
            id="start"
            aria-labelledby="start-title"
            className="relative py-20 text-white lg:py-32"
        >
            <div className="mx-auto flex max-w-[1280px] justify-center px-4 sm:px-8">
                <div className="flex w-full max-w-[760px] flex-col items-center rounded-[20px] bg-[radial-gradient(80%_60%_at_50%_0%,rgba(122,52,173,.6),transparent_70%),linear-gradient(180deg,#2A0B6E,#140B2E)] px-6 py-12 text-center shadow-[0_40px_80px_-30px_rgba(0,0,0,.7),inset_0_0_0_1px_rgba(212,196,234,.18)] sm:px-10">
                    <p className="text-xs font-bold tracking-[.14em] text-electric uppercase">
                        {t('Start tomorrow morning')}
                    </p>
                    <h2
                        id="start-title"
                        className="mt-3 text-[34px] leading-[1.08] font-extrabold tracking-[-.035em] text-balance sm:text-[46px]"
                    >
                        {t('Know where every hour of tomorrow goes.')}
                    </h2>
                    <p className="mt-5 max-w-[32em] text-base leading-7 text-pretty text-[#D9D2E8] sm:text-lg">
                        {t(
                            'Invite your team, connect Jira and Google Calendar, and start the first timer. Chronos is open source, so you can also run it on your own servers.',
                        )}
                    </p>
                    <div className="mt-8 flex w-full flex-col items-stretch justify-center gap-3 sm:w-auto sm:flex-row sm:items-center">
                        <Button
                            asChild
                            size="lg"
                            className={ELECTRIC_BUTTON_CLASSES}
                        >
                            <Link href={register()}>
                                <UserPlus aria-hidden="true" />
                                {t('Create account')}
                            </Link>
                        </Button>
                        <Button
                            asChild
                            size="lg"
                            variant="outline"
                            className={OUTLINE_ON_DARK_CLASSES}
                        >
                            <a href={docsIndex.url()}>
                                <BookOpen aria-hidden="true" />
                                {t('Read the docs')}
                            </a>
                        </Button>
                        {repositoryUrl && (
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className={OUTLINE_ON_DARK_CLASSES}
                            >
                                <a
                                    href={repositoryUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Github aria-hidden="true" />
                                    {t('Star on GitHub')}
                                </a>
                            </Button>
                        )}
                    </div>
                    <p className="mt-6 text-sm text-[#B8BCCB]">
                        <span
                            aria-live="off"
                            className="font-mono tabular-nums"
                        >
                            {now === null
                                ? '--:--'
                                : format.date(new Date(now), CLOCK_FORMAT)}
                        </span>
                        {' · '}
                        {t('Open source')}
                        {' · '}
                        {LICENSE_NAME}
                    </p>
                </div>
            </div>
        </section>
    );
}
