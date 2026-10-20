import { usePage } from '@inertiajs/react';
import StatValue from '@/components/dashboard/admin/stat-value';
import type { ScreenshotsPayload } from '@/types/admin-dashboard';

type PageProps = {
    screenshots: ScreenshotsPayload;
};

export default function ScreenshotsValue() {
    const { screenshots } = usePage<PageProps>().props;

    return (
        <StatValue
            value={String(screenshots.count)}
            caption="Captured this period"
        />
    );
}
