import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useFormat } from '@/lib/format';
import type { MonthOption, MonthTarget } from '@/lib/target-hours';
import { store, update } from '@/routes/targetHours/months';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: string;
    readonly availableMonths: readonly MonthOption[];
    readonly targets: readonly MonthTarget[];
    readonly defaultTargetMinutes: number;
    readonly editing: MonthTarget | null;
    readonly onSaved: (month: string, label: string, editing: boolean) => void;
};

const dayOptions = Array.from({ length: 23 }, (_, index) => (index + 2) * 30);

export default function TargetHoursMonthSheet({
    open,
    onOpenChange,
    organization,
    availableMonths,
    targets,
    defaultTargetMinutes,
    editing,
    onSaved,
}: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const [month, setMonth] = useState(editing?.month ?? '');
    const [mode, setMode] = useState<'per_workday' | 'month_total'>(
        editing?.mode ?? 'per_workday',
    );
    const [dayMinutes, setDayMinutes] = useState(
        editing?.mode === 'per_workday'
            ? editing.targetMinutes
            : defaultTargetMinutes,
    );
    const [totalHours, setTotalHours] = useState(
        editing?.mode === 'month_total'
            ? String(editing.targetMinutes / 60)
            : '',
    );
    const [note, setNote] = useState(editing?.note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const clearErrors = (...fields: string[]) =>
        setErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(
                    ([field]) => !fields.includes(field) && field !== 'form',
                ),
            ),
        );

    const chosenMonth = availableMonths.find(
        (option) => option.month === month,
    );
    const workdays = chosenMonth?.workdays ?? editing?.workdays ?? 0;
    const eligibleMonths = availableMonths.filter(
        (option) => !targets.some((target) => target.month === option.month),
    );
    const total = Number(totalHours);
    const formatMinutes = (minutes: number, padMinutes = false) =>
        duration(
            Math.round(minutes) * 60,
            padMinutes ? 'dashboard' : 'compact',
        );
    const describeSplit = (): string | null => {
        if (workdays === 0) {
            return null;
        }

        if (mode === 'per_workday') {
            return t('Month total: {{duration}} over {{count}} workdays', {
                duration: formatMinutes(dayMinutes * workdays, true),
                count: workdays,
            });
        }

        if (totalHours !== '' && Number.isFinite(total) && total > 0) {
            return t('About {{duration}} per workday over {{count}} workdays', {
                duration: formatMinutes((total * 60) / workdays),
                count: workdays,
            });
        }

        return null;
    };
    const split = describeSplit();

    function close(nextOpen: boolean) {
        if (!processing) {
            onOpenChange(nextOpen);
        }
    }

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();

        setErrors({});

        const payload = {
            mode,
            note: note.trim() || null,
            ...(mode === 'per_workday'
                ? { per_workday_minutes: dayMinutes }
                : { month_total_hours: total }),
        };
        const failed = () =>
            setErrors({ form: t('Could not save this month target.') });
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (serverErrors: Record<string, string>) =>
                setErrors(serverErrors),
            onHttpException: failed,
            onNetworkError: failed,
            onSuccess: () => {
                onOpenChange(false);
                onSaved(
                    month,
                    chosenMonth?.label ?? editing?.month ?? month,
                    editing !== null,
                );
            },
        };

        if (editing) {
            router.put(
                update.url({ organization, month: editing.month }),
                payload,
                options,
            );
        } else {
            router.post(
                store.url({ organization }),
                { month, ...payload },
                options,
            );
        }
    }

    return (
        <Sheet open={open} onOpenChange={close}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>
                        {editing
                            ? t('Edit month target')
                            : t('Add month target')}
                    </SheetTitle>
                    <SheetDescription>
                        {t(
                            'Choose your personal goal for this month in this organization.',
                        )}
                    </SheetDescription>
                </SheetHeader>
                <form
                    noValidate
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetBody>
                        <div className="grid gap-2">
                            <Label htmlFor="target-month">{t('Month')}</Label>
                            {editing ? (
                                <p
                                    id="target-month"
                                    className="text-sm font-medium"
                                >
                                    {chosenMonth?.label ?? editing.month}
                                </p>
                            ) : (
                                <Select
                                    value={month}
                                    onValueChange={(value) => {
                                        setMonth(value);
                                        clearErrors(
                                            'month',
                                            'month_total_hours',
                                        );
                                    }}
                                >
                                    <SelectTrigger
                                        id="target-month"
                                        aria-invalid={Boolean(errors.month)}
                                    >
                                        <SelectValue
                                            placeholder={t('Pick a month')}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {eligibleMonths.map((option) => (
                                            <SelectItem
                                                key={option.month}
                                                value={option.month}
                                            >
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            <InputError message={errors.month} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="target-mode">
                                {t('Set target as')}
                            </Label>
                            <Select
                                value={mode}
                                onValueChange={(value) => {
                                    clearErrors(
                                        'per_workday_minutes',
                                        'month_total_hours',
                                    );
                                    setMode(
                                        value as 'per_workday' | 'month_total',
                                    );
                                }}
                            >
                                <SelectTrigger id="target-mode">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="per_workday">
                                        {t('Hours per workday')}
                                    </SelectItem>
                                    <SelectItem value="month_total">
                                        {t('Total for the month')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        {mode === 'per_workday' ? (
                            <div className="grid gap-2">
                                <Label htmlFor="target-day">
                                    {t('Hours per workday')}
                                </Label>
                                <Select
                                    value={String(dayMinutes)}
                                    onValueChange={(value) => {
                                        setDayMinutes(Number(value));
                                        clearErrors('per_workday_minutes');
                                    }}
                                >
                                    <SelectTrigger
                                        id="target-day"
                                        aria-invalid={Boolean(
                                            errors.per_workday_minutes,
                                        )}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {dayOptions.map((minutes) => (
                                            <SelectItem
                                                key={minutes}
                                                value={String(minutes)}
                                            >
                                                {formatMinutes(minutes)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.per_workday_minutes}
                                />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="target-total">
                                    {t('Hours for the month')}
                                </Label>
                                <Input
                                    id="target-total"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={workdays * 24 || undefined}
                                    step={1}
                                    value={totalHours}
                                    onChange={(event) => {
                                        setTotalHours(event.target.value);
                                        clearErrors('month_total_hours');
                                    }}
                                    aria-invalid={Boolean(
                                        errors.month_total_hours,
                                    )}
                                />
                                <InputError
                                    message={errors.month_total_hours}
                                />
                            </div>
                        )}
                        {split && (
                            <p className="rounded-md bg-muted p-3 text-sm text-muted-foreground">
                                {split}
                            </p>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="target-note">
                                {t('Note (optional)')}
                            </Label>
                            <Textarea
                                id="target-note"
                                value={note}
                                maxLength={80}
                                onChange={(event) => {
                                    setNote(event.target.value);
                                    clearErrors('note');
                                }}
                                aria-invalid={Boolean(errors.note)}
                            />
                            <InputError message={errors.note} />
                        </div>
                        <InputError message={errors.form} />
                    </SheetBody>
                    <SheetFooter>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            disabled={processing}
                            onClick={() => close(false)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {processing ? t('Saving…') : t('Save target')}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
