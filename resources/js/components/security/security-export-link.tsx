import ExportCsvLink from '@/components/reports/overview/export-csv-link';
import { exportMethod } from '@/routes/security';
import type { SecurityFilters } from '@/types/security';

type Props = {
    readonly organization: string;
    readonly filters: SecurityFilters;
};

export default function SecurityExportLink({ organization, filters }: Props) {
    const query: Record<string, string> = {
        ...(filters.period === 'last-7-days' ? {} : { period: filters.period }),
        ...(filters.period === 'range'
            ? { start: filters.start, end: filters.end }
            : {}),
        ...(filters.type === null ? {} : { type: filters.type }),
        ...(filters.person === null ? {} : { person: String(filters.person) }),
        ...(filters.status === null ? {} : { status: filters.status }),
        ...(filters.search ? { search: filters.search } : {}),
    };

    return (
        <ExportCsvLink href={exportMethod({ organization }, { query }).url} />
    );
}
