import { usePage } from '@inertiajs/react';
import { Clock, ExternalLink } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import TruncatedText from '@/components/truncated-text';
import { Button } from '@/components/ui/button';
import { formatHoursShort } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { colorForProjectRank } from '@/lib/project-colors';
import { cn } from '@/lib/utils';
import type { TimeByProjectPayload } from '@/types/admin-dashboard';
import type { DashboardTracker } from '@/types/dashboard';

type PageProps = {
    timeByProject: TimeByProjectPayload;
    tracker: DashboardTracker;
};

function TimeByProjectEmptyState() {
    const { t } = useTranslation();
    const { tracker } = usePage<PageProps>().props;

    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-3 py-12 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Clock className="size-6" />
            </div>

            <div>
                <p className="font-semibold">{t('No hours tracked yet')}</p>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Time shows up here as soon as someone runs the tracker.',
                    )}
                </p>
            </div>

            <Button variant="outline" size="sm" asChild>
                <a href={tracker.launchUrl}>{t('Open Tracker')}</a>
            </Button>

            <p className="text-sm text-muted-foreground">
                {t("Don't have the tracker?")}{' '}
                {tracker.downloadUrl ? (
                    <a
                        href={tracker.downloadUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 underline underline-offset-4 hover:text-foreground"
                    >
                        {t('Download it')}
                        <ExternalLink className="size-3" />
                    </a>
                ) : (
                    t('Ask your organization owner for the installer.')
                )}
            </p>
        </div>
    );
}

export default function TimeByProjectBars() {
    const { locale } = useFormat();
    const { timeByProject } = usePage<PageProps>().props;

    if (timeByProject.length === 0) {
        return <TimeByProjectEmptyState />;
    }

    return (
        <div className="flex flex-1 flex-col gap-3">
            {timeByProject.map((slice, index) => (
                <div key={slice.key} className="flex flex-col gap-1">
                    <div className="flex items-start justify-between gap-4">
                        <TruncatedText
                            text={slice.label}
                            className="truncate text-sm font-medium"
                        />
                        <p className="shrink-0 text-sm font-light text-slate-400">
                            {formatHoursShort(slice.hours, locale)}
                        </p>
                    </div>

                    <div
                        className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-600"
                        aria-hidden="true"
                    >
                        <div
                            className={cn(
                                'h-full rounded-full',
                                colorForProjectRank(slice.key, index),
                            )}
                            style={{ width: `${slice.percentage}%` }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}
