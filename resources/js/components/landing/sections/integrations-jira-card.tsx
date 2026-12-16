import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    JIRA_DEMO_TASK,
    useTrayTimer,
} from '@/components/landing/tray/tray-timer-context';
import chronosMark from '@/images/chronos-mark.png';
import { cn } from '@/lib/utils';

const ISSUE_TITLE =
    'Retry failed card payments before marking the order as lost';
const ISSUE_ASSIGNEE = 'Ana Ribeiro';
const DESCRIPTION_LINE_WIDTHS = ['94%', '88%', '70%', '82%', '46%'] as const;
const MARK_MASK = `url(${chronosMark}) center / contain no-repeat`;

/**
 * The Jira issue with the Chronos for Jira button. It drives the shared demo timer, so the menu
 * bar at the top of the page switches to this issue; its pressed state follows that timer.
 */
export default function IntegrationsJiraCard() {
    const { t } = useTranslation();
    const { current, running, start, pause } = useTrayTimer();
    const issueKey = JIRA_DEMO_TASK.key ?? '';
    const isRunningHere = running && current.id === JIRA_DEMO_TASK.id;

    const handleClick = () => {
        if (isRunningHere) {
            pause();
            toast(t('Timer paused on {{key}}.', { key: issueKey }));

            return;
        }

        start(JIRA_DEMO_TASK);
        toast(
            t(
                'Timer started on {{key}}. The menu bar at the top now shows it.',
                { key: issueKey },
            ),
        );
    };

    return (
        <div className="flex flex-col gap-3.5 rounded-(--lp-r-md) border border-(--lp-line) bg-(--lp-page) p-[18px]">
            <div className="flex flex-wrap items-center gap-2 text-[13px] text-(--lp-ink-3)">
                <span>{JIRA_DEMO_TASK.project}</span>
                <span aria-hidden="true">/</span>
                <span className="lp-mono">{issueKey}</span>
            </div>
            <h4 className="text-[clamp(19px,2vw,23px)] leading-[1.25] font-extrabold tracking-[-0.02em]">
                {ISSUE_TITLE}
            </h4>
            <div className="grid grid-cols-[minmax(0,1fr)] gap-4 min-[561px]:grid-cols-[minmax(0,1fr)_210px]">
                <div aria-hidden="true" className="flex flex-col gap-2">
                    {DESCRIPTION_LINE_WIDTHS.map((width) => (
                        <i
                            key={width}
                            className="block h-2 rounded-sm bg-(--lp-line)"
                            style={{ width }}
                        />
                    ))}
                </div>
                <div className="flex flex-col gap-2.5 text-[13px]">
                    <button
                        type="button"
                        aria-pressed={isRunningHere}
                        onClick={handleClick}
                        className={cn(
                            'lp-live-ctl inline-flex min-h-[42px] w-full items-center justify-center gap-2 rounded-lg border-0 text-sm font-bold shadow-[0_0_0_3px_color-mix(in_srgb,var(--lp-live)_35%,transparent)] transition-colors',
                            isRunningHere
                                ? 'bg-(--lp-ink) text-(--lp-page)'
                                : 'bg-(--lp-brand) text-white hover:bg-(--lp-brand-2)',
                        )}
                    >
                        <span
                            aria-hidden="true"
                            className="inline-block size-[18px] bg-current"
                            style={{ mask: MARK_MASK, WebkitMask: MARK_MASK }}
                        />
                        {isRunningHere
                            ? t('Timer running in Chronos')
                            : t('Start Chronos timer')}
                    </button>
                    <div className="flex justify-between gap-2 text-(--lp-ink-3)">
                        <span>{t('Status')}</span>
                        <span className="rounded-sm bg-[color-mix(in_srgb,var(--lp-fill-meet)_16%,transparent)] px-2 py-0.5 text-xs font-bold text-(--lp-fill-meet)">
                            {t('In progress')}
                        </span>
                    </div>
                    <div className="flex justify-between gap-2 text-(--lp-ink-3)">
                        <span>{t('Assignee')}</span>
                        <b className="font-semibold text-(--lp-ink)">
                            {ISSUE_ASSIGNEE}
                        </b>
                    </div>
                    <div className="flex justify-between gap-2 text-(--lp-ink-3)">
                        <span>{t('Chronos task')}</span>
                        <b className="lp-mono font-semibold text-(--lp-ink)">
                            {issueKey}
                        </b>
                    </div>
                </div>
            </div>
        </div>
    );
}
