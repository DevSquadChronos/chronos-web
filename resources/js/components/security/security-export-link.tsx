import { usePage } from '@inertiajs/react';
import ExportCsvButton from '@/components/export-csv-button';
import { exportMethod } from '@/routes/security';

export default function SecurityExportLink({
    organization,
}: {
    readonly organization: string;
}) {
    const { url } = usePage();
    const query = url.includes('?') ? url.slice(url.indexOf('?')) : '';

    return (
        <ExportCsvButton
            variant="button"
            href={`${exportMethod({ organization }).url}${query}`}
        />
    );
}
