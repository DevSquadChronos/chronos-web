import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/admin/stat-value';
import type { IdleTimePayload } from '@/types/admin-dashboard';

type PageProps = {
    idleTime: IdleTimePayload;
};

function formatHours(hours: number): string {
    return hours === 0 ? '0h' : `${hours.toFixed(1)}h`;
}

export default function IdleTimeValue() {
    const { idleTime } = usePage<PageProps>().props;

    return (
        <StatValue
            value={formatHours(idleTime.hours)}
            caption={`${idleTime.percentage}% of tracked time`}
        />
    );
}
