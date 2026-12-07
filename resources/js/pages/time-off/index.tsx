import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import DateRangePicker from '@/components/time-off/date-range-picker';
import type { DateRange } from '@/components/time-off/date-range-picker';
import DayPortionPicker from '@/components/time-off/day-portion-picker';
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { eachDay } from '@/lib/calendar';
import { formatHoursMinutes, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { todayIn } from '@/lib/time-entries';
import {
    describeBalanceShortfall,
    findBalanceShortfall,
    formatBalanceHours,
    formatDayCount,
    formatPeriodLabel,
} from '@/lib/time-off';
import { cn } from '@/lib/utils';
import { cancel as cancelRoute, store as storeRoute } from '@/routes/timeOff';
import type { Organization } from '@/types';
import type {
    PtoRequestRow,
    PtoRequestStatus,
    TimeOffPageProps,
} from '@/types/time-off';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const STATUS_BADGES: Record<
    PtoRequestStatus,
    { label: string; variant: 'amber' | 'green' | 'red' }
> = {
    pending: { label: 'Pending approval', variant: 'amber' },
    approved: { label: 'Approved', variant: 'green' },
    declined: { label: 'Declined', variant: 'red' },
};

export default function TimeOff({
    timezone,
    balances,
    expectedDaySeconds,
    requests,
}: TimeOffPageProps) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
    const today = todayIn(timezone);
    const [cancelling, setCancelling] = useState<PtoRequestRow | null>(null);
    const [range, setRange] = useState<DateRange>({ start: null, end: null });
    const [cancelProcessing, setCancelProcessing] = useState(false);
    const { data, setData, post, processing, errors, reset, transform } =
        useForm<{
            dates: string[];
            hours: number | null;
        }>({ dates: [], hours: null });

    transform((form) => ({
        dates: form.dates,
        hours: form.dates.length === 1 ? form.hours : null,
    }));

    if (!organization) {
        return null;
    }

    const dayCount = data.dates.length;
    const partialHours = dayCount === 1 ? data.hours : null;
    const shortfall =
        balances === null
            ? null
            : findBalanceShortfall(
                  data.dates,
                  partialHours,
                  expectedDaySeconds,
                  balances.available,
              );
    const availableThisYear = balances?.available[today.slice(0, 4)];
    const dateErrors = Object.entries(errors)
        .filter(([key]) => key === 'dates' || key.startsWith('dates.'))
        .map(([key, message]) => ({ key, message }));

    const changeRange = (next: DateRange) => {
        const dates =
            next.start === null
                ? []
                : eachDay(next.start, next.end ?? next.start);

        setRange(next);
        setData((current) => ({
            dates,
            hours: dates.length === 1 ? current.hours : null,
        }));
    };

    const submit = () => {
        post(storeRoute.url({ organization: organization.slug }), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setRange({ start: null, end: null });
            },
        });
    };

    const confirmCancel = () => {
        if (!cancelling) {
            return;
        }

        router.post(
            cancelRoute.url({
                organization: organization.slug,
                ptoRequest: cancelling.id,
            }),
            {},
            {
                preserveScroll: true,
                onStart: () => setCancelProcessing(true),
                onError: (errors) =>
                    toast.error(
                        errors.request ?? 'The request could not be cancelled.',
                    ),
                onFinish: () => {
                    setCancelProcessing(false);
                    setCancelling(null);
                },
            },
        );
    };

    return (
        <>
            <Head title="Time off" />

            <PageHeader
                title="Time off"
                description="Pick the first and last day you want off. Each day is sent for approval."
                badges={
                    <TimeOffTabs
                        current="requests"
                        organization={organization.slug}
                    />
                }
            />

            <div className="@container">
                <div className="grid gap-6 @min-[1024px]:grid-cols-[minmax(0,22rem)_1fr]">
                    <Card className={cn(SECTION_CARD_CLASSES, 'gap-6')}>
                        <h2 className="text-base font-semibold text-foreground">
                            Request time off
                        </h2>

                        {availableThisYear !== undefined && (
                            <p
                                className="text-sm text-muted-foreground"
                                data-test="time-off-balance"
                            >
                                Available this year:{' '}
                                <span className="font-semibold text-foreground">
                                    {formatBalanceHours(availableThisYear)}
                                </span>
                            </p>
                        )}

                        <DateRangePicker
                            range={range}
                            today={today}
                            onChange={changeRange}
                        />

                        {dayCount === 1 && expectedDaySeconds > 0 && (
                            <div className="grid gap-2">
                                <DayPortionPicker
                                    hours={data.hours}
                                    maxHours={expectedDaySeconds / 3600}
                                    onChange={(hours) =>
                                        setData('hours', hours)
                                    }
                                />
                                <InputError message={errors.hours} />
                            </div>
                        )}

                        {shortfall !== null && (
                            <p
                                className="text-sm text-danger-600 dark:text-danger-400"
                                data-test="time-off-shortfall"
                            >
                                {describeBalanceShortfall(
                                    shortfall,
                                    partialHours !== null,
                                )}
                            </p>
                        )}

                        {dateErrors.map(({ key, message }) => (
                            <InputError key={key} message={message} />
                        ))}

                        <Button
                            type="button"
                            onClick={submit}
                            disabled={
                                processing ||
                                dayCount === 0 ||
                                shortfall !== null
                            }
                        >
                            {dayCount === 0
                                ? 'Request time off'
                                : shortfall !== null
                                  ? 'Not enough time off'
                                  : partialHours !== null
                                    ? `Request ${partialHours} ${partialHours === 1 ? 'hour' : 'hours'}`
                                    : `Request ${dayCount} ${dayCount === 1 ? 'day' : 'days'}`}
                        </Button>
                    </Card>

                    <Card className={SECTION_CARD_CLASSES}>
                        <h2 className="text-base font-semibold text-foreground">
                            My requests
                        </h2>

                        {requests.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                You have not requested any time off yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {requests.map((request) => (
                                    <li
                                        key={request.id}
                                        className="flex items-center justify-between gap-3 py-3"
                                    >
                                        <div>
                                            <p className="text-sm font-medium text-foreground">
                                                {formatPeriodLabel(
                                                    request,
                                                    timezone,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {request.dayCount > 1 &&
                                                    `${formatDayCount(request.dayCount)} · `}
                                                {formatHoursMinutes(
                                                    request.expectedSeconds,
                                                )}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <Badge
                                                variant={
                                                    STATUS_BADGES[
                                                        request.status
                                                    ].variant
                                                }
                                            >
                                                {
                                                    STATUS_BADGES[
                                                        request.status
                                                    ].label
                                                }
                                            </Badge>

                                            {request.canCancel && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setCancelling(request)
                                                    }
                                                >
                                                    Cancel
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>

            <AlertDialog
                open={cancelling !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelling(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Cancel this request?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {cancelling
                                ? `Your request for ${formatPeriodLabel(cancelling, timezone)} will be withdrawn.`
                                : ''}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep request</AlertDialogCancel>
                        <AlertDialogAction
                            variant="danger"
                            disabled={cancelProcessing}
                            onClick={(event) => {
                                event.preventDefault();
                                confirmCancel();
                            }}
                        >
                            Cancel request
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
