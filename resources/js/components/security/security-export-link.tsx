import { usePage } from '@inertiajs/react';
import ExportCsvLink from '@/components/reports/overview/export-csv-link';
import { exportMethod } from '@/routes/security';

export default function SecurityExportLink({
    organization,
}: {
    readonly organization: string;
}) {
    const { url } = usePage();
    const query = url.includes('?') ? url.slice(url.indexOf('?')) : '';

    return (
        <ExportCsvLink href={`${exportMethod({ organization }).url}${query}`} />
    );
}
