import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import PageHeader from '@/components/page-header';
import TimeOffTabs from '@/components/time-off/time-off-tabs';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatDateRange } from '@/lib/calendar';
import { formatHoursMinutes, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatDayLabel } from '@/lib/time-entries';
import {
    approve as approveRoute,
    decline as declineRoute,
} from '@/routes/timeOff';
import type { Organization } from '@/types';
import type {
    PtoApprovalRow,
    TimeOffApprovalsPageProps,
    UpcomingTimeOffRow,
} from '@/types/time-off';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const formatPeriodLabel = (
    period: Pick<PtoApprovalRow, 'date' | 'endDate'>,
    timezone: string,
    locale: string,
): string =>
    period.date === period.endDate
        ? formatDayLabel(period.date, timezone, locale)
        : formatDateRange(period.date, period.endDate, true, locale);

type SectionProps = {
    readonly title: string;
    readonly emptyMessage: string;
    readonly rows: readonly PtoApprovalRow[];
    readonly timezone: string;
    readonly processing: boolean;
    readonly onApprove: (row: PtoApprovalRow) => void;
    readonly onDecline: (row: PtoApprovalRow) => void;
};

function Section({
    title,
    emptyMessage,
    rows,
    timezone,
    processing,
    onApprove,
    onDecline,
}: SectionProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <Card className={SECTION_CARD_CLASSES}>
            <h2 className="text-base font-semibold text-foreground">{title}</h2>

            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyMessage}</p>
            ) : (
                <ul className="divide-y divide-border">
                    {rows.map((row) => (
                        <li
                            key={row.id}
                            className="flex items-center justify-between gap-3 py-3"
                        >
                            <div>
                                <p className="text-sm font-medium text-foreground">
                                    {row.requester.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatPeriodLabel(row, timezone, locale)} ·{' '}
                                    {row.dayCount > 1 &&
                                        `${t('{{count}} days', { count: row.dayCount })} · `}
                                    {formatHoursMinutes(
                                        row.expectedSeconds,
                                        locale,
                                    )}
                                </p>
                            </div>

                            <div className="flex items-center gap-2">
                                {row.canDecline && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing}
                                        onClick={() => onDecline(row)}
                                    >
                                        {t('Decline')}
                                    </Button>
                                )}
                                {row.canApprove && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={processing}
                                        onClick={() => onApprove(row)}
                                    >
                                        {t('Approve')}
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

type UpcomingSectionProps = {
    readonly rows: readonly UpcomingTimeOffRow[];
    readonly timezone: string;
};

function UpcomingSection({ rows, timezone }: UpcomingSectionProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <Card className={SECTION_CARD_CLASSES}>
            <h2 className="text-base font-semibold text-foreground">
                {t('Upcoming time off')}
            </h2>

            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('Nobody on the team has time off coming up.')}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {rows.map((row) => (
                        <li key={row.id} className="py-3">
                            <p className="text-sm font-medium text-foreground">
                                {row.person.name}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {formatDayLabel(row.date, timezone, locale)} ·{' '}
                                {formatHoursMinutes(row.seconds, locale)}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

export default function TimeOffApprovals({
    timezone,
    pending,
    upcoming,
    declined,
}: TimeOffApprovalsPageProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
    const [declining, setDeclining] = useState<PtoApprovalRow | null>(null);
    const [processing, setProcessing] = useState(false);

    if (!organization) {
        return null;
    }

    const decide = (
        route: typeof approveRoute | typeof declineRoute,
        row: PtoApprovalRow,
        onFinish?: () => void,
    ) => {
        router.post(
            route.url({ organization: organization.slug, ptoRequest: row.id }),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onError: (errors) =>
                    toast.error(
                        errors.request ??
                            t('The request could not be updated.'),
                    ),
                onFinish: () => {
                    setProcessing(false);
                    onFinish?.();
                },
            },
        );
    };

    const approve = (row: PtoApprovalRow) => decide(approveRoute, row);

    return (
        <>
            <Head title={t('Time off approvals')} />

            <PageHeader
                title={t('Time off approvals')}
                description={t(
                    'Approve or decline time off requested by your team, and see who is off.',
                )}
                badges={
                    <TimeOffTabs
                        current="approvals"
                        organization={organization.slug}
                    />
                }
            />

            <div className="@container">
                <div className="grid gap-6 @min-[1024px]:grid-cols-2">
                    <Section
                        title={t('Pending')}
                        emptyMessage={t(
                            'No requests are waiting for approval.',
                        )}
                        rows={pending}
                        timezone={timezone}
                        processing={processing}
                        onApprove={approve}
                        onDecline={setDeclining}
                    />
                    <UpcomingSection rows={upcoming} timezone={timezone} />
                    <Section
                        title={t('Declined')}
                        emptyMessage={t('No declined requests.')}
                        rows={declined}
                        timezone={timezone}
                        processing={processing}
                        onApprove={approve}
                        onDecline={setDeclining}
                    />
                </div>
            </div>

            <AlertDialog
                open={declining !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeclining(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t('Decline this request?')}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {declining
                                ? t(
                                      '{{name}} will be told the request for {{period}} was declined. You can still approve it later.',
                                      {
                                          name: declining.requester.name,
                                          period: formatPeriodLabel(
                                              declining,
                                              timezone,
                                              locale,
                                          ),
                                      },
                                  )
                                : ''}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('Keep request')}
                        </AlertDialogCancel>
                        <AlertDialogAction
                            variant="danger"
                            disabled={processing}
                            onClick={(event) => {
                                event.preventDefault();

                                if (declining) {
                                    decide(declineRoute, declining, () =>
                                        setDeclining(null),
                                    );
                                }
                            }}
                        >
                            {t('Decline request')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
