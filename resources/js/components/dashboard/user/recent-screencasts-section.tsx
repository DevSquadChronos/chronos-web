import { usePage } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import ScreencastCard from '@/components/dashboard/screencast-card';
import SectionEmptyState, {
    NothingToShowYet,
} from '@/components/dashboard/section-empty-state';
import { useFormat } from '@/lib/format';
import { formatTimeOfDay, localDateOf } from '@/lib/time-entries';
import { index as screencastsIndex } from '@/routes/screencasts';
import type {
    UserDashboardRecentScreencasts,
    UserDashboardSummary,
} from '@/types/user-dashboard';

type PageProps = {
    recentScreencasts: UserDashboardRecentScreencasts;
    summary?: UserDashboardSummary;
};

type Props = {
    readonly timezone: string;
    readonly organization: string;
};

export default function RecentScreencastsSection({
    timezone,
    organization,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { recentScreencasts, summary } = usePage<PageProps>().props;

    if (recentScreencasts.data.length === 0) {
        return summary?.trackedSeconds === 0 ? (
            <NothingToShowYet />
        ) : (
            <SectionEmptyState
                icon={Camera}
                tone="no-results"
                title={t('dashboard.screencasts.none')}
            />
        );
    }

    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-4">
            {recentScreencasts.data.map((capture) => {
                const time = formatTimeOfDay(
                    capture.capturedAt,
                    timezone,
                    locale,
                );

                return (
                    <ScreencastCard
                        key={capture.id}
                        href={screencastsIndex.url(
                            { organization },
                            {
                                query: {
                                    view: 'day',
                                    date: localDateOf(
                                        capture.capturedAt,
                                        timezone,
                                    ),
                                },
                            },
                        )}
                        thumbnailUrl={capture.thumbnailUrl}
                        alt={t('dashboard.screencasts.altAt', { time })}
                    >
                        <span className="text-sm font-medium text-muted-foreground tabular-nums">
                            {time}
                        </span>
                    </ScreencastCard>
                );
            })}
        </div>
    );
}
