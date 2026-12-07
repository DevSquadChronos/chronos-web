import TruncatedText from '@/components/truncated-text';
import { formatHoursShort } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { TimeByProjectPayload } from '@/types/admin-dashboard';

type TimeByProjectAllBarsProps = {
    readonly data: TimeByProjectPayload;
};

export default function TimeByProjectAllBars({
    data,
}: TimeByProjectAllBarsProps) {
    const { locale, number } = useFormat();

    return (
        <div className="flex flex-col gap-3">
            {data.map((slice) => (
                <div key={slice.key} className="flex flex-col gap-1">
                    <div className="flex items-start justify-between gap-4">
                        <TruncatedText
                            text={slice.label}
                            className="truncate text-sm font-medium"
                        />
                        <p className="shrink-0 text-sm font-light text-slate-400">
                            {formatHoursShort(slice.hours, locale)} ·{' '}
                            {number(slice.percentage)}%
                        </p>
                    </div>

                    <div
                        className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-600"
                        aria-hidden="true"
                    >
                        <div
                            className="h-full rounded-full bg-indigo-700"
                            style={{ width: `${slice.percentage}%` }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}
