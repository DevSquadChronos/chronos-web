import { formatHours } from '@/lib/time-by-project';
import type { TimeByProjectPayload } from '@/types/dashboard';

type TimeByProjectAllBarsProps = {
    readonly data: TimeByProjectPayload;
};

export default function TimeByProjectAllBars({
    data,
}: TimeByProjectAllBarsProps) {
    return (
        <div className="flex flex-col gap-3">
            {data.map((slice) => (
                <div key={slice.key} className="flex flex-col gap-1">
                    <div className="flex items-start justify-between gap-4">
                        <p className="truncate text-sm font-medium">
                            {slice.label}
                        </p>
                        <p className="shrink-0 text-sm font-light text-slate-400">
                            {formatHours(slice.hours)} · {slice.percentage}%
                        </p>
                    </div>

                    <div
                        className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-600"
                        aria-hidden="true"
                    >
                        <div
                            // bg-indigo-700 is the Chronos "brand-solid" token, the same
                            // hex in light and dark mode — no dark: variant needed here.
                            className="h-full rounded-full bg-indigo-700"
                            style={{ width: `${slice.percentage}%` }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}
