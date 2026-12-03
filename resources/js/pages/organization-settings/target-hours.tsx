import { Head, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import TargetHoursMonthSheet from '@/components/organization-settings/target-hours-month-sheet';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useFormat } from '@/lib/format';
import type { MonthOption, MonthTarget } from '@/lib/target-hours';
import { update as updateDefault } from '@/routes/targetHours/default';
import { destroy, restore } from '@/routes/targetHours/months';
import type { Organization } from '@/types';

type PageProps = {
    readonly defaultTargetMinutes: number;
    readonly accountTimezone: string;
    readonly currentMonth: string;
    readonly availableMonths: MonthOption[];
    readonly targets?: MonthTarget[];
    readonly organizations: Organization[];
    readonly currentOrganizationId: number | null;
};

const options = Array.from({ length: 23 }, (_, index) => (index + 2) * 30);

export default function TargetHours() {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const {
        defaultTargetMinutes,
        accountTimezone,
        availableMonths,
        targets,
        organizations,
        currentOrganizationId,
    } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
    const [pendingMinutes, setPendingMinutes] = useState<number | null>(null);
    const selectedMinutes = pendingMinutes ?? defaultTargetMinutes;
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editing, setEditing] = useState<MonthTarget | null>(null);
    const undoToast = useRef<string | number | null>(null);
    const defaultUndoVersion = useRef(0);
    const resetUndoToasts = useRef(new Map<string, string | number>());
    const [resettingMonth, setResettingMonth] = useState<string | null>(null);

    if (!organization) {
        return null;
    }

    const formatMinutes = (minutes: number, padMinutes = false) =>
        duration(
            Math.round(minutes) * 60,
            padMinutes ? 'dashboard' : 'compact',
        );

    const args = { organization: organization.slug };

    const save = (next: number, previous: number, isUndo = false) => {
        if (saving || next === previous) {
            return;
        }

        setSaving(true);
        setError(null);
        setPendingMinutes(next);
        router.put(
            updateDefault(args).url,
            { default_target_minutes: next },
            {
                preserveScroll: true,
                onSuccess: () => {
                    const version = ++defaultUndoVersion.current;

                    if (undoToast.current !== null) {
                        toast.dismiss(undoToast.current);
                    }

                    if (isUndo) {
                        toast.success(
                            t('Default target restored to {{duration}} a day', {
                                duration: formatMinutes(next),
                            }),
                        );
                        undoToast.current = null;

                        return;
                    }

                    undoToast.current = toast.success(
                        t('Default target set to {{duration}} a day', {
                            duration: formatMinutes(next),
                        }),
                        {
                            duration: 5000,
                            action: {
                                label: t('Undo'),
                                onClick: () => {
                                    if (
                                        defaultUndoVersion.current === version
                                    ) {
                                        save(previous, next, true);
                                    }
                                },
                            },
                        },
                    );
                },
                onError: (errors) => {
                    setError(
                        errors.default_target_minutes ??
                            t('Could not save your target.'),
                    );
                },
                onHttpException: () =>
                    setError(t('Could not save your target.')),
                onNetworkError: () =>
                    setError(t('Could not save your target.')),
                onFinish: () => {
                    setPendingMinutes(null);
                    setSaving(false);
                },
            },
        );
    };

    const dismissResetUndo = (month: string) => {
        const id = resetUndoToasts.current.get(month);

        if (id !== undefined) {
            toast.dismiss(id);
            resetUndoToasts.current.delete(month);
        }
    };

    const resetFailed = () => {
        toast.error(t('Could not reset this month target.'));
    };
    const restoreFailed = () => {
        toast.error(t('Could not restore this month target.'));
    };

    const resetMonth = (target: MonthTarget, label: string) => {
        setResettingMonth(target.month);
        router.delete(destroy.url({ ...args, month: target.month }), {
            preserveScroll: true,
            onSuccess: () => {
                dismissResetUndo(target.month);
                const id = toast.success(
                    t('{{month}} uses the default again', { month: label }),
                    {
                        duration: 5000,
                        action: {
                            label: t('Undo'),
                            onClick: () => {
                                if (
                                    resetUndoToasts.current.get(
                                        target.month,
                                    ) !== id
                                ) {
                                    return;
                                }

                                router.post(
                                    restore.url({
                                        ...args,
                                        month: target.month,
                                    }),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            dismissResetUndo(target.month);
                                            toast.success(
                                                t('{{month}} target restored', {
                                                    month: label,
                                                }),
                                            );
                                        },
                                        onError: restoreFailed,
                                        onHttpException: restoreFailed,
                                        onNetworkError: restoreFailed,
                                    },
                                );
                            },
                        },
                    },
                );
                resetUndoToasts.current.set(target.month, id);
            },
            onError: resetFailed,
            onHttpException: resetFailed,
            onNetworkError: resetFailed,
            onFinish: () => setResettingMonth(null),
        });
    };

    return (
        <>
            <Head title={t('Target hours')} />
            <div className="flex max-w-3xl flex-col gap-4">
                <Card>
                    <CardContent className="space-y-6">
                        <Heading
                            variant="small"
                            title={t('Default target')}
                            description={t(
                                'Your goal for each workday when a month has no separate target. Standard is 8h a day.',
                            )}
                        />
                        <div className="grid max-w-56 gap-2">
                            <Label htmlFor="default-target">
                                {t('Hours per workday')}
                            </Label>
                            <Select
                                value={String(selectedMinutes)}
                                disabled={saving}
                                onValueChange={(value) =>
                                    save(Number(value), defaultTargetMinutes)
                                }
                            >
                                <SelectTrigger id="default-target">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.map((minutes) => (
                                        <SelectItem
                                            key={minutes}
                                            value={String(minutes)}
                                        >
                                            {formatMinutes(minutes)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={error ?? undefined} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="space-y-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <Heading
                                variant="small"
                                title={t('Month targets')}
                                description={t(
                                    'Set a different goal for selected months. Months follow your account timezone ({{timezone}}).',
                                    { timezone: accountTimezone },
                                )}
                            />
                            <Button
                                type="button"
                                size="sm"
                                disabled={
                                    targets === undefined ||
                                    availableMonths.every((option) =>
                                        targets.some(
                                            (target) =>
                                                target.month === option.month,
                                        ),
                                    )
                                }
                                onClick={() => {
                                    setEditing(null);
                                    setSheetOpen(true);
                                }}
                            >
                                {t('Add month')}
                            </Button>
                        </div>
                        {targets === undefined ? (
                            <div
                                aria-label={t('Loading month targets')}
                                className="space-y-3"
                            >
                                <Skeleton className="h-16 w-full" />
                                <Skeleton className="h-16 w-full" />
                            </div>
                        ) : targets.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'Every upcoming month uses the default of {{duration}} a day.',
                                    {
                                        duration: formatMinutes(
                                            defaultTargetMinutes,
                                            true,
                                        ),
                                    },
                                )}
                            </p>
                        ) : (
                            <ul className="divide-y divide-divider">
                                {targets.map((target) => {
                                    const option = availableMonths.find(
                                        (candidate) =>
                                            candidate.month === target.month,
                                    );

                                    return (
                                        <li
                                            key={target.month}
                                            className="flex flex-col gap-3 py-4 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-semibold">
                                                    {option?.label ??
                                                        target.month}
                                                </p>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {[
                                                        target.mode ===
                                                        'month_total'
                                                            ? t('Month total')
                                                            : t('Per workday'),
                                                        t(
                                                            '{{count}} workdays',
                                                            {
                                                                count: target.workdays,
                                                            },
                                                        ),
                                                        target.note,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </p>
                                                <p className="text-sm">
                                                    {t(
                                                        '{{duration}} total · {{daily}}',
                                                        {
                                                            duration:
                                                                formatMinutes(
                                                                    target.monthTotalMinutes,
                                                                ),
                                                            daily:
                                                                target.mode ===
                                                                'month_total'
                                                                    ? t(
                                                                          'about {{duration}} per workday',
                                                                          {
                                                                              duration:
                                                                                  formatMinutes(
                                                                                      target.dailyDisplayMinutes,
                                                                                  ),
                                                                          },
                                                                      )
                                                                    : t(
                                                                          '{{duration}} per workday',
                                                                          {
                                                                              duration:
                                                                                  formatMinutes(
                                                                                      target.dailyDisplayMinutes,
                                                                                  ),
                                                                          },
                                                                      ),
                                                        },
                                                    )}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline-neutral"
                                                    onClick={() => {
                                                        setEditing(target);
                                                        setSheetOpen(true);
                                                    }}
                                                >
                                                    {t('Edit')}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={
                                                        resettingMonth ===
                                                        target.month
                                                    }
                                                    onClick={() =>
                                                        resetMonth(
                                                            target,
                                                            option?.label ??
                                                                target.month,
                                                        )
                                                    }
                                                >
                                                    {t('Use default')}
                                                </Button>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
            {sheetOpen && (
                <TargetHoursMonthSheet
                    open
                    onOpenChange={setSheetOpen}
                    organization={organization.slug}
                    availableMonths={availableMonths}
                    targets={targets ?? []}
                    defaultTargetMinutes={defaultTargetMinutes}
                    editing={editing}
                    onSaved={(month, label, wasEditing) => {
                        dismissResetUndo(month);
                        toast.success(
                            wasEditing
                                ? t('{{month}} target updated', {
                                      month: label,
                                  })
                                : t('{{month}} target set', { month: label }),
                        );
                    }}
                />
            )}
        </>
    );
}
