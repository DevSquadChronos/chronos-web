import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import IntegrationsCalendar from '@/components/landing/sections/integrations-calendar';
import LandingSection, {
    SectionStamp,
} from '@/components/landing/sections/landing-section';
import { cn } from '@/lib/utils';

const ASSISTANT_PAUSED_KEY = 'Chronos-142';
const ASSISTANT_TASK_KEY = 'Chronos-145';
const ASSISTANT_TASK_NAME = 'Refund webhook';

const JIRA_CHIP_KEYS = [
    'Issue keys on tasks',
    'Linked projects',
    'Sync from Jira',
] as const;
const JIRA_TASKS = [
    { key: 'Chronos-142', name: 'Checkout retries' },
    { key: 'Chronos-145', name: 'Refund webhook' },
    { key: 'Chronos-151', name: 'Retry failed card payments' },
] as const;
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

    return (
        <LandingSection id="integrations" headingId="integrations-h">
            <div className="lp-wrap">
                <div className="mb-[clamp(36px,5vw,56px)] grid items-end gap-x-[clamp(24px,5vw,64px)] gap-y-5 min-[861px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                    <div className="min-w-0">
                        <SectionStamp id="integrations" />
                        <h2 id="integrations-h">
                            {t('Starts where the work is written down.')}
                        </h2>
                    </div>
                    <p className="lp-lede min-w-0">
                        {t(
                            'Your Jira issues become Chronos tasks with their key. Your calendar sits next to your tracked time. Everything else talks to Chronos through its API.',
                        )}
                    </p>
                </div>

                <div className="grid grid-cols-12 gap-[clamp(16px,2.4vw,28px)]">
                    <IntegrationsCalendar />

                    <div className="col-span-12 flex min-w-0 flex-col gap-3 rounded-(--lp-r-lg) border border-(--lp-line) bg-(--lp-surface) p-[clamp(16px,2.4vw,26px)] text-[15px] text-(--lp-ink-2) min-[1101px]:col-span-5">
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
                    </div>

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
                                    'Pause my timer and add 20 minutes to {{task}} for this morning.',
                                    { task: ASSISTANT_TASK_KEY },
                                )}
                            </p>
                            <p className="max-w-[92%] self-start rounded-[14px] rounded-bl-sm border border-(--lp-line) bg-(--lp-surface) px-[13px] py-[9px] text-[14px] text-(--lp-ink)">
                                {t(
                                    'Paused {{paused}}. Added 20 minutes to {{task}}, {{name}}.',
                                    {
                                        paused: ASSISTANT_PAUSED_KEY,
                                        task: ASSISTANT_TASK_KEY,
                                        name: ASSISTANT_TASK_NAME,
                                    },
                                )}
                            </p>
                        </div>
                    </TextCard>

                    <TextCard title={t('API access')}>
                        <p>
                            {t(
                                'Create an organisation API key, then read worked hours and idle time, or add time off, from your own scripts and tools.',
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

function Chips({ children }: { readonly children: ReactNode }) {
    return <ul className="flex flex-wrap gap-1.5">{children}</ul>;
}

function Chip({ children }: { readonly children: ReactNode }) {
    return (
        <li className="rounded-md bg-(--lp-surface-2) px-2.5 py-1 text-[13px] font-semibold text-(--lp-ink-2)">
            {children}
        </li>
    );
}
