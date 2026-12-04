import { Head, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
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
import { dailyTargetLabel, formatTargetDuration } from '@/lib/target-hours';
import type { MonthOption, MonthTarget } from '@/lib/target-hours';
import {
    destroy as clearDefault,
    update as updateDefault,
} from '@/routes/targetHours/default';
import { destroy, restore } from '@/routes/targetHours/months';
import type { Organization } from '@/types';

type PageProps = {
    readonly defaultTargetMinutes: number;
    readonly hasPersonalDefault: boolean;
    readonly workHoursMinutes: number;
    readonly weeklyHours: number;
    readonly accountTimezone: string;
    readonly currentMonth: string;
    readonly availableMonths: MonthOption[];
    readonly targets?: MonthTarget[];
    readonly organizations: Organization[];
    readonly currentOrganizationId: number | null;
};

const options = Array.from({ length: 23 }, (_, index) => (index + 2) * 30);

export default function TargetHours() {
    const {
        defaultTargetMinutes,
        hasPersonalDefault,
        workHoursMinutes,
        weeklyHours,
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

    const args = { organization: organization.slug };

    const save = (next: number, previous: number, isUndo = false) => {
        if (saving || (!isUndo && next === previous)) {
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
                            `Default target restored to ${formatTargetDuration(next)} a day`,
                        );
                        undoToast.current = null;

                        return;
                    }

                    undoToast.current = toast.success(
                        `Default target set to ${formatTargetDuration(next)} a day`,
                        {
                            duration: 5000,
                            action: {
                                label: 'Undo',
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
                            'Could not save your target.',
                    );
                },
                onHttpException: () => setError('Could not save your target.'),
                onNetworkError: () => setError('Could not save your target.'),
                onFinish: () => {
                    setPendingMinutes(null);
                    setSaving(false);
                },
            },
        );
    };

    const followWorkHours = () => {
        if (saving || !hasPersonalDefault) {
            return;
        }

        const previous = defaultTargetMinutes;
        const failed = () => setError('Could not follow your Work hours.');

        setSaving(true);
        setError(null);
        router.delete(clearDefault(args).url, {
            preserveScroll: true,
            onSuccess: () => {
                const version = ++defaultUndoVersion.current;

                if (undoToast.current !== null) {
                    toast.dismiss(undoToast.current);
                }

                undoToast.current = toast.success(
                    `Default target follows your Work hours again (${formatTargetDuration(workHoursMinutes)} a day)`,
                    {
                        duration: 5000,
                        action: {
                            label: 'Undo',
                            onClick: () => {
                                if (defaultUndoVersion.current === version) {
                                    save(previous, workHoursMinutes, true);
                                }
                            },
                        },
                    },
                );
            },
            onError: failed,
            onHttpException: failed,
            onNetworkError: failed,
            onFinish: () => setSaving(false),
        });
    };

    const dismissResetUndo = (month: string) => {
        const id = resetUndoToasts.current.get(month);

        if (id !== undefined) {
            toast.dismiss(id);
            resetUndoToasts.current.delete(month);
        }
    };

    const resetFailed = () => {
        toast.error('Could not reset this month target.');
    };
    const restoreFailed = () => {
        toast.error('Could not restore this month target.');
    };

    const resetMonth = (target: MonthTarget, label: string) => {
        setResettingMonth(target.month);
        router.delete(destroy.url({ ...args, month: target.month }), {
            preserveScroll: true,
            onSuccess: () => {
                dismissResetUndo(target.month);
                const id = toast.success(`${label} uses the default again`, {
                    duration: 5000,
                    action: {
                        label: 'Undo',
                        onClick: () => {
                            if (
                                resetUndoToasts.current.get(target.month) !== id
                            ) {
                                return;
                            }

                            router.post(
                                restore.url({ ...args, month: target.month }),
                                {},
                                {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        dismissResetUndo(target.month);
                                        toast.success(
                                            `${label} target restored`,
                                        );
                                    },
                                    onError: restoreFailed,
                                    onHttpException: restoreFailed,
                                    onNetworkError: restoreFailed,
                                },
                            );
                        },
                    },
                });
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
            <Head title="Target hours" />
            <div className="flex max-w-3xl flex-col gap-4">
                <Card>
                    <CardContent className="space-y-6">
                        <Heading
                            variant="small"
                            title="Default target"
                            description="Your goal for each workday when a month has no separate target."
                        />
                        <div className="grid gap-2">
                            <Label htmlFor="default-target">
                                Hours per workday
                            </Label>
                            <div className="flex flex-wrap items-center gap-2">
                                <Select
                                    value={String(selectedMinutes)}
                                    disabled={saving}
                                    onValueChange={(value) =>
                                        save(
                                            Number(value),
                                            defaultTargetMinutes,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="default-target"
                                        className="w-56"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.map((minutes) => (
                                            <SelectItem
                                                key={minutes}
                                                value={String(minutes)}
                                            >
                                                {formatTargetDuration(minutes)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {hasPersonalDefault && (
                                    <Button
                                        type="button"
                                        size="lg"
                                        disabled={saving}
                                        onClick={followWorkHours}
                                    >
                                        Follow Work Hours Recommendation
                                    </Button>
                                )}
                            </div>
                            <InputError message={error ?? undefined} />
                            <p className="text-[13px]/[18px] text-muted-foreground">
                                {hasPersonalDefault
                                    ? `Set by you, so it stays when your Work hours change. Work hours recommend ${formatTargetDuration(workHoursMinutes)} a day.`
                                    : `Follows your Work hours: ${weeklyHours}h a week over 5 workdays, rounded up to 30 minutes.`}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="space-y-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <Heading
                                variant="small"
                                title="Month targets"
                                description={`Set a different goal for selected months. Months follow your account timezone (${accountTimezone}).`}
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
                                Add month
                            </Button>
                        </div>
                        {targets === undefined ? (
                            <div
                                aria-label="Loading month targets"
                                className="space-y-3"
                            >
                                <Skeleton className="h-16 w-full" />
                                <Skeleton className="h-16 w-full" />
                            </div>
                        ) : targets.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Every upcoming month uses the default of{' '}
                                {formatTargetDuration(
                                    defaultTargetMinutes,
                                    true,
                                )}{' '}
                                a day.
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
                                                    {target.mode ===
                                                    'month_total'
                                                        ? 'Month total'
                                                        : 'Per workday'}{' '}
                                                    · {target.workdays} workdays
                                                    {target.note
                                                        ? ` · ${target.note}`
                                                        : ''}
                                                </p>
                                                <p className="text-sm">
                                                    {formatTargetDuration(
                                                        target.monthTotalMinutes,
                                                    )}{' '}
                                                    total ·{' '}
                                                    {dailyTargetLabel(target)}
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
                                                    Edit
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
                                                    Use default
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
                            `${label} target ${wasEditing ? 'updated' : 'set'}`,
                        );
                    }}
                />
            )}
        </>
    );
}
