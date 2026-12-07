import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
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
import { formatHoursMinutes, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { formatDayLabel } from '@/lib/time-entries';
import { formatDayCount, formatPeriodLabel } from '@/lib/time-off';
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
                                    {formatPeriodLabel(row, timezone)} ·{' '}
                                    {row.dayCount > 1 &&
                                        `${formatDayCount(row.dayCount)} · `}
                                    {formatHoursMinutes(row.expectedSeconds)}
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
                                        Decline
                                    </Button>
                                )}
                                {row.canApprove && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={processing}
                                        onClick={() => onApprove(row)}
                                    >
                                        Approve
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
    return (
        <Card className={SECTION_CARD_CLASSES}>
            <h2 className="text-base font-semibold text-foreground">
                Upcoming time off
            </h2>

            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nobody on the team has time off coming up.
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {rows.map((row) => (
                        <li key={row.id} className="py-3">
                            <p className="text-sm font-medium text-foreground">
                                {row.person.name}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {formatDayLabel(row.date, timezone)} ·{' '}
                                {formatHoursMinutes(row.seconds)}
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
                        errors.request ?? 'The request could not be updated.',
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
            <Head title="Time off approvals" />

            <PageHeader
                title="Time off approvals"
                description="Approve or decline time off requested by your team, and see who is off."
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
                        title="Pending"
                        emptyMessage="No requests are waiting for approval."
                        rows={pending}
                        timezone={timezone}
                        processing={processing}
                        onApprove={approve}
                        onDecline={setDeclining}
                    />
                    <UpcomingSection rows={upcoming} timezone={timezone} />
                    <Section
                        title="Declined"
                        emptyMessage="No declined requests."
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
                            Decline this request?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {declining
                                ? `${declining.requester.name} will be told the request for ${formatPeriodLabel(declining, timezone)} was declined. You can still approve it later.`
                                : ''}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep request</AlertDialogCancel>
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
                            Decline request
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
