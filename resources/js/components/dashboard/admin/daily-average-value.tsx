import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/admin/stat-value';
import type { DailyAveragePayload } from '@/types/admin-dashboard';

type PageProps = {
    dailyAverage: DailyAveragePayload;
};

function formatHours(hours: number): string {
    return hours === 0 ? '0h' : `${hours.toFixed(1)}h`;
}

export default function DailyAverageValue() {
    const { dailyAverage } = usePage<PageProps>().props;

    return (
        <StatValue
            value={formatHours(dailyAverage.hours)}
            caption="Across active days"
        />
    );
}
