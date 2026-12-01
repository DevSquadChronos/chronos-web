import { useTranslation } from 'react-i18next';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import {
    PATTERN_LABEL_KEYS,
    SUSPICIOUS_ACTIVITY_FRAME_CLASSES,
} from '@/components/reports/suspicious-activity/patterns';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

const NUMERIC = 'px-4 text-right whitespace-nowrap tabular-nums';

export default function SuspiciousActivityPeopleTable({ report }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title={t('Suspicious activity by person')}
                description={t(
                    'People with at least one event in the period, most events first.',
                )}
            />

            <div
                className={`${SUSPICIOUS_ACTIVITY_FRAME_CLASSES} overflow-x-auto`}
            >
                <table className="w-full min-w-max text-[13px]/[18px] font-medium text-body">
                    <caption className="sr-only">
                        {t('Suspicious activity events by person and pattern')}
                    </caption>
                    <thead className={TABLE_HEAD_BAND_CLASSES}>
                        <tr className="h-11 text-xs font-bold tracking-[0.08em] text-white uppercase">
                            <th scope="col" className="px-6 text-left">
                                {t('Person')}
                            </th>
                            <th scope="col" className="px-4 text-right">
                                {t('Total')}
                            </th>
                            {report.patterns.map((total) => (
                                <th
                                    key={total.pattern}
                                    scope="col"
                                    className="px-4 text-right"
                                >
                                    {t(PATTERN_LABEL_KEYS[total.pattern])}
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
                                    {number(person.total)}
                                </td>
                                {report.patterns.map((total) => (
                                    <td key={total.pattern} className={NUMERIC}>
                                        {number(person.counts[total.pattern])}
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
