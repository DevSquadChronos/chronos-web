import { InfiniteScroll, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DashboardWidget from '@/components/dashboard-widget';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import UserAvatar from '@/components/user-avatar';
import { formatHoursDecimal } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { TeamActivityPayload } from '@/types/admin-dashboard';
import type { DashboardTracker } from '@/types/dashboard';

type PageProps = {
    teamActivity: TeamActivityPayload;
    tracker: DashboardTracker;
};

type TeamActivityListProps = {
    readonly title: string;
};

function TeamActivitySkeletonRow() {
    return (
        <div className="flex items-center justify-between gap-4">
            <div className="flex min-w-0 items-center gap-3">
                <Skeleton className="size-8 shrink-0 rounded-full" />
                <div className="flex flex-col gap-2">
                    <Skeleton className="h-4 w-32" />
                    <Skeleton className="h-3 w-20" />
                </div>
            </div>

            <Skeleton className="h-4 w-8 shrink-0" />
        </div>
    );
}

function TeamActivityRows() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { teamActivity } = usePage<PageProps>().props;

    if (teamActivity.data.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('No tracked time in this period yet.')}
            </p>
        );
    }

    return (
        <InfiniteScroll
            data="teamActivity"
            buffer={0}
            as="div"
            className="flex flex-col gap-5"
            loading={
                <div className="mt-5">
                    <TeamActivitySkeletonRow />
                </div>
            }
        >
            {teamActivity.data.map((member) => (
                <div
                    key={member.userId}
                    className="flex items-center justify-between gap-4"
                >
                    <div className="flex min-w-0 items-center gap-3">
                        <UserAvatar user={member} />
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                {member.name}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                {member.role}
                            </p>
                        </div>
                    </div>

                    <span className="shrink-0 text-sm font-medium tabular-nums">
                        {formatHoursDecimal(member.hours, locale)}
                    </span>
                </div>
            ))}
        </InfiniteScroll>
    );
}

export default function TeamActivityList({ title }: TeamActivityListProps) {
    const { t } = useTranslation();
    const { tracker } = usePage<PageProps>().props;

    return (
        <Card>
            <CardHeader className="flex items-center justify-between gap-4">
                <CardTitle>{title}</CardTitle>
                <Button variant="link" size="sm" className="gap-1" asChild>
                    <a href={tracker.launchUrl}>
                        {t('Open Tracker')}
                        <ArrowRight className="size-4" />
                    </a>
                </Button>
            </CardHeader>

            <CardContent>
                <div className="max-h-96 overflow-y-auto pr-4">
                    <DashboardWidget
                        slot="teamActivity"
                        fallback={
                            <div className="flex flex-col gap-5">
                                {['first', 'second', 'third', 'fourth'].map(
                                    (row) => (
                                        <TeamActivitySkeletonRow
                                            key={`team-activity-${row}`}
                                        />
                                    ),
                                )}
                            </div>
                        }
                    >
                        <TeamActivityRows />
                    </DashboardWidget>
                </div>
            </CardContent>
        </Card>
    );
}
