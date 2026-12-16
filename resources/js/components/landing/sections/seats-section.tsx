import { useTranslation } from 'react-i18next';
import LandingSection, {
    SectionStamp,
} from '@/components/landing/sections/landing-section';

type Seat = {
    readonly titleKey: string;
    readonly descriptionKey: string;
    readonly items: ReadonlyArray<{
        readonly titleKey: string;
        readonly descriptionKey: string;
    }>;
};

const SEATS: ReadonlyArray<Seat> = [
    {
        titleKey: 'If you track',
        descriptionKey: 'Stay in your work. Chronos stays in the menu bar.',
        items: [
            {
                titleKey: 'Menu-bar timer.',
                descriptionKey:
                    'Task, elapsed time and timebox countdown, always in sight.',
            },
            {
                titleKey: 'Timeboxes per task.',
                descriptionKey:
                    'Get a notification at the limit, or have the timer pause.',
            },
            {
                titleKey: 'Reminders.',
                descriptionKey: 'A nudge when you forgot to start tracking.',
            },
            {
                titleKey: 'Your screencasts.',
                descriptionKey:
                    'Delete your own when your organization allows it, with a short undo.',
            },
            {
                titleKey: 'Ask your assistant.',
                descriptionKey:
                    'Start, pause or edit your own time from Claude, ChatGPT or Cursor over MCP.',
            },
        ],
    },
    {
        titleKey: 'If you lead',
        descriptionKey: 'See who is working now and where the week is heading.',
        items: [
            {
                titleKey: 'Working now.',
                descriptionKey:
                    "A live view of who is tracking, in each member's time zone.",
            },
            {
                titleKey: 'Expected hours.',
                descriptionKey:
                    'Weekly expected hours per member and monthly hour targets.',
            },
            {
                titleKey: 'Time off.',
                descriptionKey: 'Members request PTO, you approve or decline.',
            },
            {
                titleKey: 'Alerts.',
                descriptionKey:
                    'Hours on a task, share of the task estimate, idle share of the day.',
            },
            {
                titleKey: 'Monday summary.',
                descriptionKey:
                    'A team email every Monday from 07:00 that flags what needs a look.',
            },
        ],
    },
    {
        titleKey: 'If you run it',
        descriptionKey:
            'Decide what is recorded, who sees it and how people sign in.',
        items: [
            {
                titleKey: 'Custom roles.',
                descriptionKey: 'Build roles from individual permissions.',
            },
            {
                titleKey: 'Sign-in.',
                descriptionKey:
                    'Google sign-in, and a 2FA requirement for the whole organization.',
            },
            {
                titleKey: 'Screencast policy.',
                descriptionKey:
                    'Every 5, 10 or 15 minutes, set per organization, role or member, with optional blur.',
            },
            {
                titleKey: 'Idle time.',
                descriptionKey:
                    'Choose how long before Chronos asks "Are you still working?"',
            },
            {
                titleKey: 'API key.',
                descriptionKey: 'An organization key for the REST API.',
            },
        ],
    },
];

/** "Three seats at the same table.": what Chronos offers the person tracking, leading and running it. */
export default function SeatsSection() {
    const { t } = useTranslation();

    return (
        <LandingSection
            id="seats"
            headingId="seats-h"
            className="lp-section-flush"
        >
            <div className="lp-wrap">
                <div className="mb-[clamp(36px,5vw,56px)] grid items-end gap-x-[clamp(24px,5vw,64px)] gap-y-5 min-[861px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                    <div className="min-w-0">
                        <SectionStamp id="seats" />
                        <h2 id="seats-h">
                            {t('Three seats at the same table.')}
                        </h2>
                    </div>
                    <p className="lp-lede min-w-0">
                        {t(
                            'The person tracking, the person leading and the person running the server each get their own view of the same hours.',
                        )}
                    </p>
                </div>

                <div className="grid border-t-2 border-(--lp-ink) min-[901px]:grid-cols-3">
                    {SEATS.map((seat) => (
                        <article
                            key={seat.titleKey}
                            className="flex min-w-0 flex-col gap-[18px] pt-7 pb-2 max-[900px]:not-first:border-t max-[900px]:not-first:border-(--lp-line-strong) min-[901px]:pr-[clamp(16px,2.4vw,32px)] min-[901px]:not-first:border-l min-[901px]:not-first:border-(--lp-line) min-[901px]:not-first:pl-[clamp(16px,2.4vw,32px)]"
                        >
                            <div className="flex flex-col gap-1.5">
                                <h3 className="text-[clamp(24px,2.4vw,30px)] tracking-[-0.03em]">
                                    {t(seat.titleKey)}
                                </h3>
                                <p className="text-[15px] text-(--lp-ink-2)">
                                    {t(seat.descriptionKey)}
                                </p>
                            </div>
                            <ul className="m-0 flex list-none flex-col p-0">
                                {seat.items.map((item) => (
                                    <li
                                        key={item.titleKey}
                                        className="grid grid-cols-[22px_minmax(0,1fr)] gap-2.5 border-t border-(--lp-line) py-3 text-[15.5px] leading-normal"
                                    >
                                        <svg
                                            viewBox="0 0 24 24"
                                            className="mt-[3px] size-[18px] text-(--lp-brand-ink)"
                                            aria-hidden="true"
                                        >
                                            <path
                                                d="m5 12.5 4.2 4.2L19 7"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="2.4"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                            />
                                        </svg>
                                        <span>
                                            <b>{t(item.titleKey)}</b>{' '}
                                            <span className="text-(--lp-ink-2)">
                                                {t(item.descriptionKey)}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </article>
                    ))}
                </div>
            </div>
        </LandingSection>
    );
}
