import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/stat-value';
import type { TotalTrackedPayload } from '@/types/dashboard';

type PageProps = {
    totalTracked: TotalTrackedPayload;
};

function formatHours(hours: number): string {
    return hours === 0 ? '0h' : `${hours.toFixed(1)}h`;
}

function formatContributors(contributors: number): string {
    return `${contributors} ${contributors === 1 ? 'contributor' : 'contributors'}`;
}

export default function TotalTrackedValue() {
    const { totalTracked } = usePage<PageProps>().props;

    return (
        <StatValue
            value={formatHours(totalTracked.hours)}
            caption={
                totalTracked.contributors === undefined
                    ? undefined
                    : formatContributors(totalTracked.contributors)
            }
        />
    );
}
