import { usePage } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import ScreencastCard from '@/components/dashboard/screencast-card';
import SectionEmptyState, {
    NothingToShowYet,
} from '@/components/dashboard/section-empty-state';
import UserAvatar from '@/components/user-avatar';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatTimeOfDay, localDateOf } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import { index as screencastsIndex } from '@/routes/screencasts';
import type {
    TeamDashboardRecentScreencasts,
    TeamDashboardSummary,
} from '@/types/dashboard';

type PageProps = {
    recentScreencasts: TeamDashboardRecentScreencasts;
    summary?: TeamDashboardSummary;
};

type Props = {
    readonly organization: string;
    readonly timezone: string;
};

export default function TeamScreencastsSection({
    organization,
    timezone,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { recentScreencasts, summary } = usePage<PageProps>().props;

    if (recentScreencasts.data.length === 0) {
        return summary?.trackedSeconds === 0 ? (
            <NothingToShowYet
                body={t(
                    'This fills in once the selected people track time in the period.',
                )}
            />
        ) : (
            <SectionEmptyState
                icon={Camera}
                tone="no-results"
                title={t('No screencasts in this period')}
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
                                    member: capture.person.id,
                                    view: 'day',
                                    date: localDateOf(
                                        capture.capturedAt,
                                        timezone,
                                    ),
                                },
                            },
                        )}
                        thumbnailUrl={capture.thumbnailUrl}
                        alt={t('Screencast at {{time}}', { time })}
                    >
                        <div className="flex min-w-0 items-center gap-2">
                            <UserAvatar
                                user={capture.person}
                                className="size-7"
                                fallbackClassName={cn(
                                    AVATAR_INITIALS_CLASSES,
                                    'text-[11px]',
                                )}
                            />
                            <div className="flex min-w-0 flex-col gap-0.5">
                                <span className="truncate text-[13px]/[18px] font-medium text-foreground">
                                    {capture.person.name}
                                </span>
                                <span className="truncate text-xs/4 font-medium text-muted-foreground tabular-nums">
                                    {time}
                                </span>
                            </div>
                        </div>
                    </ScreencastCard>
                );
            })}
        </div>
    );
}
