import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import { SUSPICIOUS_ACTIVITY_FRAME_CLASSES } from '@/components/reports/suspicious-activity/patterns';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

const NUMERIC = 'px-4 text-right whitespace-nowrap tabular-nums';

export default function SuspiciousActivityPeopleTable({ report }: Props) {
    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title="Suspicious activity by person"
                description="People with at least one event in the period, most events first."
            />

            <div
                className={`${SUSPICIOUS_ACTIVITY_FRAME_CLASSES} overflow-x-auto`}
            >
                <table className="w-full min-w-max text-[13px]/[18px] font-medium text-body">
                    <caption className="sr-only">
                        Suspicious activity events by person and pattern
                    </caption>
                    <thead className={TABLE_HEAD_BAND_CLASSES}>
                        <tr className="h-11 text-xs font-bold tracking-[0.08em] text-white uppercase">
                            <th scope="col" className="px-6 text-left">
                                Person
                            </th>
                            <th scope="col" className="px-4 text-right">
                                Total
                            </th>
                            {report.patterns.map((total) => (
                                <th
                                    key={total.pattern}
                                    scope="col"
                                    className="px-4 text-right"
                                >
                                    {total.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {report.people.map((person) => (
                            <tr
                                key={person.userId}
                                className="h-11 border-t border-divider"
                            >
                                <th
                                    scope="row"
                                    className="px-6 text-left font-medium"
                                >
                                    {person.name}
                                </th>
                                <td
                                    className={`${NUMERIC} font-semibold text-foreground`}
                                >
                                    {person.total}
                                </td>
                                {report.patterns.map((total) => (
                                    <td key={total.pattern} className={NUMERIC}>
                                        {person.counts[total.pattern]}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
