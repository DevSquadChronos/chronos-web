import { useTranslation } from 'react-i18next';
import chronosMark from '@/images/chronos-mark.png';
import { fillExampleValues } from '@/lib/alerts';
import type { AlertSummary } from '@/types/alerts';

type Props = {
    readonly title: string;
    readonly message: string;
    readonly summary: AlertSummary;
};

function SummaryRow({
    title,
    meta,
    value,
}: {
    readonly title: string;
    readonly meta: string;
    readonly value?: number;
}) {
    const { t } = useTranslation();

    return (
        <div className="flex items-center gap-3 border-b border-divider py-3 last:border-b-0">
            <div className="flex min-w-0 flex-col gap-0.5">
                <span className="text-sm/5 font-semibold text-foreground">
                    {title}
                </span>
                <span className="text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                    {meta}
                </span>
            </div>
            {value !== undefined && (
                <div className="ms-auto flex shrink-0 flex-col items-end gap-0.5">
                    <span className="text-sm/5 font-bold text-foreground tabular-nums">
                        {value}
                    </span>
                    <span className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {t('alerts.preview.people', { count: value })}
                    </span>
                </div>
            )}
        </div>
    );
}

export default function AlertNotificationPreview({
    title,
    message,
    summary,
}: Props) {
    const { t } = useTranslation();
    const examples = {
        '{task}': t('alerts.preview.example.task'),
        '{project}': t('alerts.preview.example.project'),
    };

    return (
        <div className="flex flex-col gap-5">
            <div className="flex justify-center rounded-xl bg-sidebar px-4 py-5">
                <div
                    aria-label={t('alerts.preview.label')}
                    className="grid w-full max-w-[360px] grid-cols-[36px_minmax(0,1fr)] gap-3 rounded-2xl border border-border bg-popover px-4 py-3 shadow-lg"
                >
                    <img
                        src={chronosMark}
                        alt=""
                        className="size-9 rounded-lg bg-oxford object-contain p-1"
                    />
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <div className="flex justify-between gap-2 text-[13px]/[18px] font-medium text-muted-foreground">
                            <span>Chronos</span>
                            <span>{t('alerts.preview.now')}</span>
                        </div>
                        <div className="text-sm/5 font-semibold text-foreground">
                            {title}
                        </div>
                        <div className="text-[13px]/[18px] font-medium text-pretty break-words text-body">
                            {fillExampleValues(message, examples)}
                        </div>
                    </div>
                </div>
            </div>

            <div className="flex flex-col">
                <SummaryRow
                    title={t('alerts.preview.sentWhen')}
                    meta={summary.triggerSummary}
                />
                <SummaryRow
                    title={t('alerts.preview.appliesTo')}
                    meta={`${summary.projectsLabel} · ${summary.peopleLabel}`}
                    value={summary.reach}
                />
                <SummaryRow
                    title={t('alerts.preview.notifies')}
                    meta={summary.notifiesLabel}
                />
            </div>
        </div>
    );
}
