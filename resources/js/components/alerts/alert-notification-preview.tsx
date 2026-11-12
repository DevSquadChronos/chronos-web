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
                        {value === 1 ? 'person' : 'people'}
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
    return (
        <div className="flex flex-col gap-5">
            <div className="flex justify-center rounded-xl bg-sidebar px-4 py-5">
                <div
                    aria-label="Notification preview"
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
                            <span>now</span>
                        </div>
                        <div className="text-sm/5 font-semibold text-foreground">
                            {title}
                        </div>
                        <div className="text-[13px]/[18px] font-medium text-pretty break-words text-body">
                            {fillExampleValues(message)}
                        </div>
                    </div>
                </div>
            </div>

            <div className="flex flex-col">
                <SummaryRow title="Sent when" meta={summary.triggerSummary} />
                <SummaryRow
                    title="Applies to"
                    meta={`${summary.projectsLabel} · ${summary.peopleLabel}`}
                    value={summary.reach}
                />
                <SummaryRow title="Notifies" meta={summary.notifiesLabel} />
            </div>
        </div>
    );
}
