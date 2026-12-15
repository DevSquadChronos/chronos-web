import { useTranslation } from 'react-i18next';

/** Opening panel of the workday section; its heading labels `section#day`. */
export default function WorkdayIntro() {
    const { t } = useTranslation();

    return (
        <div className="mx-auto max-w-[1280px] px-4 sm:px-8">
            <div className="max-w-[820px] rounded-[20px] bg-card/95 p-6 text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] backdrop-blur sm:p-10 dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]">
                <p className="text-xs font-bold tracking-[.14em] text-brand uppercase">
                    {t('A workday in Chronos')}
                </p>
                <h2
                    id="day-title"
                    className="mt-3 max-w-[16em] text-[34px] leading-[1.08] font-extrabold tracking-[-.035em] text-balance sm:text-[46px]"
                >
                    {t('From the first timer to the weekly report.')}
                </h2>
                <p className="mt-5 max-w-[36em] text-base leading-relaxed text-pretty text-body sm:text-lg">
                    {t(
                        'Start the timer from the desktop app for macOS, bring in Jira issues and calendar meetings, see activity and who is working now, then close the week with reports or a question to your AI assistant. Chronos keeps the whole day in one place and stays out of the way while you work.',
                    )}
                </p>
            </div>
        </div>
    );
}
