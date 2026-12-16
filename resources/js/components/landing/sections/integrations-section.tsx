import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    CARD_RETRY_TASK,
    CHECKOUT_TASK,
    REFUND_TASK,
} from '@/components/landing/demo-data';
import { Chip, Chips } from '@/components/landing/sections/chips';
import IntegrationsCalendar from '@/components/landing/sections/integrations-calendar';
import LandingCard from '@/components/landing/sections/landing-card';
import LandingSection from '@/components/landing/sections/landing-section';
import SectionHeader from '@/components/landing/sections/section-header';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

/** The finished entry the assistant moves to another task: yesterday at 15:00. */
const ASSISTANT_ENTRY_MINUTE = 900;

const JIRA_CHIP_KEYS = [
    'Issue keys on tasks',
    'Linked projects',
    'Sync from Jira',
] as const;
const JIRA_TASKS = [CHECKOUT_TASK, REFUND_TASK, CARD_RETRY_TASK] as const;
const API_CHIP_KEYS = ['Worked hours', 'Idle time', 'Add time off'] as const;
const IMPORT_CHIP_KEYS = [
    'Users',
    'Projects',
    'Tasks',
    'Time entries',
] as const;

/** "Integrations": Jira, Google Calendar, MCP, the API and the Time Doctor import. */
export default function IntegrationsSection() {
    const { t } = useTranslation();
    const format = useFormat();
    const entryTime = format.date(
        workdayDate(ASSISTANT_ENTRY_MINUTE),
        CLOCK_FORMAT,
    );

    return (
        <LandingSection id="integrations" headingId="integrations-h">
            <div className="lp-wrap">
                <SectionHeader
                    id="integrations"
                    headingId="integrations-h"
                    title={t('Starts where the work is written down.')}
                    lede={t(
                        'Your Jira issues become Chronos tasks with their key. Your calendar sits next to your tracked time. Everything else talks to Chronos through its API.',
                    )}
                />

                <div className="grid grid-cols-12 gap-[clamp(16px,2.4vw,28px)]">
                    <IntegrationsCalendar />

                    <LandingCard className="col-span-12 flex flex-col gap-3 text-[15px] text-(--lp-ink-2) min-[1101px]:col-span-5">
                        <h3 className="text-(--lp-ink)">{t('Jira')}</h3>
                        <p>
                            {t(
                                'Link a Jira project to a Chronos project and its issues become tasks, with their key, ready to start from the menu bar.',
                            )}
                        </p>
                        <div
                            role="img"
                            aria-label={t(
                                'Illustration of Jira issues listed as Chronos tasks',
                            )}
                        >
                            <ul className="m-0 flex list-none flex-col gap-1.5 rounded-(--lp-r-md) border border-(--lp-line) bg-(--lp-page) p-2.5">
                                {JIRA_TASKS.map((task) => (
                                    <li
                                        key={task.key}
                                        className="flex min-w-0 items-center gap-2.5 rounded-md bg-(--lp-surface) px-2.5 py-2 text-[13.5px]"
                                    >
                                        <span className="lp-mono flex-none text-[12.5px] font-bold text-(--lp-brand-ink)">
                                            {task.key}
                                        </span>
                                        <span className="truncate text-(--lp-ink)">
                                            {task.name}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <Chips>
                            {JIRA_CHIP_KEYS.map((key) => (
                                <Chip key={key}>{t(key)}</Chip>
                            ))}
                        </Chips>
                    </LandingCard>

                    <TextCard title={t('AI assistants (MCP)')}>
                        <p>
                            {t(
                                "Connect Claude, ChatGPT, Cursor or another MCP client. Ask about the time you're allowed to see, and start, pause or edit your own.",
                            )}
                        </p>
                        <div
                            role="group"
                            aria-label={t('Example assistant conversation')}
                            className="mt-1 flex flex-col gap-2 text-sm leading-[1.45]"
                        >
                            <p className="max-w-[92%] self-end rounded-[14px] rounded-br-sm bg-(--lp-brand) px-[13px] py-[9px] text-[14px] text-white">
                                {t(
                                    "Pause my timer and move yesterday's {{time}} entry to {{task}}. I logged it on the wrong task.",
                                    { time: entryTime, task: REFUND_TASK.key },
                                )}
                            </p>
                            <p className="max-w-[92%] self-start rounded-[14px] rounded-bl-sm border border-(--lp-line) bg-(--lp-surface) px-[13px] py-[9px] text-[14px] text-(--lp-ink)">
                                {t(
                                    "Paused {{paused}}. Moved yesterday's {{time}} entry to {{task}}, {{name}}, with your reason in its edit history.",
                                    {
                                        paused: CHECKOUT_TASK.key,
                                        time: entryTime,
                                        task: REFUND_TASK.key,
                                        name: REFUND_TASK.name,
                                    },
                                )}
                            </p>
                        </div>
                    </TextCard>

                    <TextCard title={t('API access')}>
                        <p>
                            {t(
                                'Create an organization API key, then read worked hours and idle time, or add time off, from your own scripts and tools.',
                            )}
                        </p>
                        <Chips>
                            {API_CHIP_KEYS.map((key) => (
                                <Chip key={key}>{t(key)}</Chip>
                            ))}
                        </Chips>
                    </TextCard>

                    <TextCard
                        title={t('Moving from {{app}}', { app: 'Time Doctor' })}
                        isLast
                    >
                        <p>
                            {t(
                                'Bring your history with you. The import covers:',
                            )}
                        </p>
                        <Chips>
                            {IMPORT_CHIP_KEYS.map((key) => (
                                <Chip key={key}>{t(key)}</Chip>
                            ))}
                        </Chips>
                    </TextCard>
                </div>
            </div>
        </LandingSection>
    );
}

function TextCard({
    title,
    isLast = false,
    children,
}: {
    readonly title: string;
    readonly isLast?: boolean;
    readonly children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'col-span-12 flex min-w-0 flex-col gap-3 border-t-2 border-(--lp-ink) pt-[18px] text-[15.5px] text-(--lp-ink-2) min-[1101px]:col-span-4',
                !isLast && 'min-[641px]:col-span-6',
            )}
        >
            <h3 className="text-(--lp-ink)">{title}</h3>
            {children}
        </div>
    );
}
