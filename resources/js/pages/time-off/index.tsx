import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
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
import { eachDay, formatDateRange } from '@/lib/calendar';
import { formatHoursMinutes, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatDayLabel, todayIn } from '@/lib/time-entries';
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
    {
        labelKey: string;
        labelContext?: string;
        variant: 'amber' | 'green' | 'red';
    }
> = {
    pending: { labelKey: 'Pending approval', variant: 'amber' },
    approved: {
        labelKey: 'Approved',
        labelContext: 'status',
        variant: 'green',
    },
    declined: { labelKey: 'Declined', labelContext: 'status', variant: 'red' },
};

export default function TimeOff({
    timezone,
    expectedDaySeconds,
    requests,
}: TimeOffPageProps) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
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
    const dateErrors = Object.entries(errors)
        .filter(([key]) => key === 'dates' || key.startsWith('dates.'))
        .map(([key, message]) => ({ key, message }));

    const periodLabel = (period: Pick<PtoRequestRow, 'date' | 'endDate'>) =>
        period.date === period.endDate
            ? formatDayLabel(period.date, timezone, locale)
            : formatDateRange(period.date, period.endDate, true, locale);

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
                        errors.request ??
                            t('The request could not be cancelled.'),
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
            <Head title={t('Time off')} />

            <PageHeader
                title={t('Time off')}
                description={t(
                    'Pick the first and last day you want off. Each day is sent for approval.',
                )}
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
                            {t('Request time off')}
                        </h2>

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

                        {dateErrors.map(({ key, message }) => (
                            <InputError key={key} message={message} />
                        ))}

                        <Button
                            type="button"
                            onClick={submit}
                            disabled={processing || dayCount === 0}
                        >
                            {dayCount === 0
                                ? t('Request time off')
                                : partialHours !== null
                                  ? t('Request {{hours}} hours', {
                                        count: partialHours,
                                        hours: number(partialHours),
                                    })
                                  : t('Request {{count}} days', {
                                        count: dayCount,
                                    })}
                        </Button>
                    </Card>

                    <Card className={SECTION_CARD_CLASSES}>
                        <h2 className="text-base font-semibold text-foreground">
                            {t('My requests')}
                        </h2>

                        {requests.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('You have not requested any time off yet.')}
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
                                                {periodLabel(request)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {request.dayCount > 1 &&
                                                    `${t('{{count}} days', { count: request.dayCount })} · `}
                                                {formatHoursMinutes(
                                                    request.expectedSeconds,
                                                    locale,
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
                                                {t(
                                                    STATUS_BADGES[
                                                        request.status
                                                    ].labelKey,
                                                    {
                                                        context:
                                                            STATUS_BADGES[
                                                                request.status
                                                            ].labelContext,
                                                    },
                                                )}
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
                                                    {t('Cancel')}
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
                            {t('Cancel this request?')}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {cancelling
                                ? t(
                                      'Your request for {{period}} will be withdrawn.',
                                      { period: periodLabel(cancelling) },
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
                            disabled={cancelProcessing}
                            onClick={(event) => {
                                event.preventDefault();
                                confirmCancel();
                            }}
                        >
                            {t('Cancel request')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
