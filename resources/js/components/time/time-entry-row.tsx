import { Link } from '@inertiajs/react';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    ArrowUpRightIcon,
    CheckIcon,
    LockIcon,
    PencilIcon,
    Trash2Icon,
    XIcon,
} from 'lucide-react';
import type { ComponentProps } from 'react';
import { useTranslation } from 'react-i18next';
import ClockInput from '@/components/time/clock-input';
import EntryCombobox from '@/components/time/entry-combobox';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { BAND_CELL, BAND_ROW } from '@/lib/band-table';
import { formatDashboardDuration } from '@/lib/dashboard';
import { formatDate, useFormat } from '@/lib/format';
import {
    addMinutesToClock,
    clockMinutes,
    clockToInstant,
    formatTime,
    timeFormatFor,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import { edit as editRoute } from '@/routes/time';
import type {
    CarriedOverRow,
    EditTimeProjectOption,
    EditTimeTaskOption,
    NotWorkingRow as GapRow,
    TimeEntryProject,
    TimeEntryRow as EntryRow,
    TimeEntryTask,
} from '@/types/time-entries';

export const INTERVAL_ERRORS_ID = 'interval-errors';

export function Cell({ className, ...props }: Readonly<ComponentProps<'td'>>) {
    return <td className={cn(BAND_CELL, className)} {...props} />;
}

function Row({ className, ...props }: Readonly<ComponentProps<'tr'>>) {
    return <tr className={cn(BAND_ROW, className)} {...props} />;
}

export type EntryDraft = {
    startedClock: string;
    endedClock: string;
    projectId: string | null;
    taskId: string | null;
    newTaskTitle: string | null;
    reason: string;
};

type ReadProps = {
    readonly entry: EntryRow;
    readonly timezone: string;
    readonly highlighted: boolean;
    readonly canEdit: boolean;
    readonly onEdit: () => void;
    readonly onDelete: () => void;
};

export function TimeEntryReadRow({
    entry,
    timezone,
    highlighted,
    canEdit,
    onEdit,
    onDelete,
}: ReadProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
    const isPto = entry.source === 'pto';
    const muted = entry.isRunning && 'text-muted-foreground';
    const startedLabel = formatTime(entry.startedAt, timezone, timeFormat);

    return (
        <Row
            data-entry-id={entry.id}
            data-adjusted={entry.isManuallyAdjusted || undefined}
            data-pto={isPto || undefined}
            className={cn(
                isPto
                    ? 'bg-timeline-pto/14'
                    : entry.isManuallyAdjusted && 'bg-timeline-adjusted/14',
                highlighted && 'ring-2 ring-ring ring-inset',
            )}
        >
            <Cell className={cn('text-right tabular-nums', muted)}>
                {startedLabel}
            </Cell>
            <Cell className={cn('text-right tabular-nums', muted)}>
                {entry.endedAt === null ? (
                    <Badge variant="neutral">{t('Running')}</Badge>
                ) : (
                    formatTime(entry.endedAt, timezone, timeFormat)
                )}
            </Cell>
            <Cell className={cn('text-right tabular-nums', muted)}>
                {formatDashboardDuration(entry.trackedSeconds, locale)}
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <TruncatedText text={entry.project?.name ?? t('PTO')} />
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <TruncatedText text={entry.task?.title ?? '—'} />
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <TruncatedText text={entry.reason ?? '—'} />
                {entry.changedBy !== null && (
                    <span className="block text-xs text-muted-foreground">
                        {t('Changed by {{name}}', {
                            name: entry.changedBy.name,
                        })}
                    </span>
                )}
            </Cell>
            <Cell>
                {!canEdit && <span className="text-muted-foreground">—</span>}
                {canEdit && isPto && (
                    <div className="flex items-center justify-end">
                        <span
                            role="img"
                            title={t('PTO is locked')}
                            aria-label={t('PTO is locked')}
                            className="inline-flex size-8 items-center justify-center text-muted-foreground"
                        >
                            <LockIcon className="size-4" />
                        </span>
                    </div>
                )}
                {canEdit && !isPto && (
                    <div className="flex items-center justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            data-entry-edit
                            onClick={onEdit}
                            disabled={entry.isRunning}
                            aria-label={t(
                                'Edit the interval starting at {{time}}',
                                {
                                    time: startedLabel,
                                },
                            )}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <PencilIcon className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={onDelete}
                            disabled={entry.isRunning}
                            aria-label={t(
                                'Remove the interval starting at {{time}}',
                                {
                                    time: startedLabel,
                                },
                            )}
                            className="text-muted-foreground hover:text-danger-600 dark:hover:text-danger-400"
                        >
                            <Trash2Icon className="size-4" />
                        </Button>
                    </div>
                )}
            </Cell>
        </Row>
    );
}

export function NotWorkingReadRow({
    gap,
    timezone,
    canEdit,
    onEdit,
}: {
    readonly gap: GapRow;
    readonly timezone: string;
    readonly canEdit: boolean;
    readonly onEdit: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
    const startedLabel = formatTime(gap.startedAt, timezone, timeFormat);

    return (
        <Row
            data-not-working={gap.startedAt}
            className="font-normal text-muted-foreground/70"
        >
            <Cell className="text-right tabular-nums">{startedLabel}</Cell>
            <Cell className="text-right tabular-nums">
                {formatTime(gap.endedAt, timezone, timeFormat)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatDashboardDuration(gap.seconds, locale)}
            </Cell>
            <Cell>{t('Not working')}</Cell>
            <Cell>{t('Not working')}</Cell>
            <Cell>—</Cell>
            <Cell>
                {canEdit && (
                    <div className="flex items-center justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            data-gap-edit
                            onClick={onEdit}
                            aria-label={t(
                                'Add time in the not working gap starting at {{time}}',
                                {
                                    time: startedLabel,
                                },
                            )}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <PencilIcon className="size-4" />
                        </Button>
                    </div>
                )}
            </Cell>
        </Row>
    );
}

export function CarriedOverReadRow({
    row,
    date,
    timezone,
    organization,
    memberId,
}: {
    readonly row: CarriedOverRow;
    readonly date: string;
    readonly timezone: string;
    readonly organization: string;
    readonly memberId: number | null;
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
    const dayStart = clockToInstant('00:00', date, timezone) ?? row.endedAt;
    const seconds = Math.max(
        0,
        (Date.parse(row.endedAt) - Date.parse(dayStart)) / 1000,
    );
    const previousLabel = formatDate(
        new Date(`${row.previousDate}T00:00:00`),
        { month: 'short', day: 'numeric' },
        locale,
    );
    const href = editRoute.url(
        { organization },
        {
            query:
                memberId === null
                    ? { entry: row.id }
                    : { entry: row.id, member: memberId },
        },
    );

    return (
        <Row
            data-carried-over={row.id}
            className="text-muted-foreground italic"
        >
            <Cell className="text-right tabular-nums">
                {formatTime(dayStart, timezone, timeFormat)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatTime(row.endedAt, timezone, timeFormat)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatDashboardDuration(seconds, locale)}
            </Cell>
            <Cell className="max-w-56 truncate">
                <TruncatedText text={row.label} />
            </Cell>
            <Cell>—</Cell>
            <Cell>—</Cell>
            <Cell>
                <div className="flex items-center justify-end gap-1">
                    <Link
                        href={href}
                        preserveScroll
                        aria-label={t(
                            'Open {{date}} where this interval started',
                            {
                                date: previousLabel,
                            },
                        )}
                        title={t('Open {{date}}', {
                            date: previousLabel,
                        })}
                        className="inline-flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ArrowUpRightIcon className="size-4" />
                    </Link>
                </div>
            </Cell>
        </Row>
    );
}

/**
 * While the saved times are kept, show the time the entry counts: saving keeps it,
 * including any time removed by deleting screencasts. New times show their length.
 */
function draftDuration(
    draft: EntryDraft,
    locale: string,
    savedTotal: SavedTotal | null,
): string {
    if (
        savedTotal !== null &&
        draft.startedClock === savedTotal.startedClock &&
        draft.endedClock === savedTotal.endedClock
    ) {
        return formatDashboardDuration(savedTotal.seconds, locale);
    }

    const started = clockMinutes(draft.startedClock);
    const ended = clockMinutes(draft.endedClock);

    if (started === null || ended === null || ended <= started) {
        return '—';
    }

    return formatDashboardDuration((ended - started) * 60, locale);
}

function taskLabel(task: Readonly<EditTimeTaskOption>): string {
    return task.jiraKey === null
        ? task.title
        : `${task.jiraKey} · ${task.title}`;
}

type SavedTotal = {
    readonly startedClock: string;
    readonly endedClock: string;
    readonly seconds: number;
};

type EditProps = {
    readonly draft: EntryDraft;
    readonly savedTotal?: SavedTotal | null;
    readonly projects: readonly EditTimeProjectOption[];
    readonly errors: Readonly<Record<string, string>>;
    readonly processing: boolean;
    readonly isAddRow?: boolean;
    readonly currentProject?: TimeEntryProject | null;
    readonly currentTask?: TimeEntryTask | null;
    readonly startedSuggestion?: string;
    readonly limitToNowIn?: string;
    readonly earliest?: string;
    readonly latest?: string;
    readonly above?: EntryRow | null;
    readonly below?: EntryRow | null;
    readonly onChange: (draft: EntryDraft) => void;
    readonly onCancel: () => void;
    readonly onConfirm: () => void;
};

export function TimeEntryEditRow({
    draft,
    savedTotal = null,
    projects,
    errors,
    processing,
    isAddRow = false,
    currentProject = null,
    currentTask = null,
    startedSuggestion,
    limitToNowIn,
    earliest,
    latest,
    above = null,
    below = null,
    onChange,
    onCancel,
    onConfirm,
}: EditProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
    const copyFrom = (neighbor: EntryRow | null): (() => void) | undefined => {
        const neighborProjectId = neighbor?.project?.id;

        if (
            neighbor === null ||
            neighborProjectId === undefined ||
            !projects.some((option) => option.id === neighborProjectId)
        ) {
            return undefined;
        }

        return () =>
            onChange({
                ...draft,
                projectId: String(neighborProjectId),
                taskId:
                    neighbor.task === null || neighbor.task.isAdHoc
                        ? null
                        : String(neighbor.task.id),
                newTaskTitle: null,
            });
    };

    const copyAbove = copyFrom(above);
    const copyBelow = copyFrom(below);

    const endedSuggestion =
        addMinutesToClock(draft.startedClock, 60) ||
        addMinutesToClock(startedSuggestion ?? '', 60) ||
        undefined;

    const project =
        projects.find((option) => String(option.id) === draft.projectId) ??
        null;

    const projectOptions = projects.map((option) => ({
        value: String(option.id),
        label: option.name,
    }));

    if (
        currentProject !== null &&
        !projects.some((option) => option.id === currentProject.id)
    ) {
        projectOptions.push({
            value: String(currentProject.id),
            label: currentProject.name,
        });
    }

    const projectTasks = project?.tasks ?? [];

    const taskOptions = projectTasks.map((task) => ({
        value: String(task.id),
        label: taskLabel(task),
    }));

    if (
        currentTask !== null &&
        String(currentTask.id) === draft.taskId &&
        !projectTasks.some((task) => task.id === currentTask.id)
    ) {
        taskOptions.push({
            value: String(currentTask.id),
            label: currentTask.isAdHoc
                ? t('{{title}} (one-off)', { title: currentTask.title })
                : taskLabel(currentTask),
        });
    }

    if (draft.newTaskTitle !== null) {
        taskOptions.push({
            value: `new:${draft.newTaskTitle}`,
            label: t('{{title}} (one-off)', { title: draft.newTaskTitle }),
        });
    }

    const taskValue =
        draft.newTaskTitle === null
            ? draft.taskId
            : `new:${draft.newTaskTitle}`;

    return (
        <Row
            data-add-row={isAddRow || undefined}
            data-editing-row={!isAddRow || undefined}
        >
            <Cell>
                <ClockInput
                    autoFocus={!isAddRow}
                    value={draft.startedClock}
                    onChange={(startedClock) =>
                        onChange({ ...draft, startedClock })
                    }
                    ariaLabel={t('Time started')}
                    format={timeFormat}
                    suggested={startedSuggestion}
                    earliest={earliest}
                    latest={latest}
                    invalid={Boolean(errors.started_at)}
                    errorId={INTERVAL_ERRORS_ID}
                />
            </Cell>
            <Cell>
                <ClockInput
                    value={draft.endedClock}
                    onChange={(endedClock) =>
                        onChange({ ...draft, endedClock })
                    }
                    ariaLabel={t('Time ended')}
                    limitToNowIn={limitToNowIn}
                    earliest={earliest}
                    latest={latest}
                    format={timeFormat}
                    anchor={draft.startedClock || undefined}
                    suggested={endedSuggestion}
                    invalid={
                        Boolean(errors.ended_at) || Boolean(errors.overlap)
                    }
                    errorId={INTERVAL_ERRORS_ID}
                />
            </Cell>
            <Cell className="text-right font-semibold text-muted-foreground tabular-nums">
                {draftDuration(draft, locale, savedTotal)}
            </Cell>
            <Cell>
                <EntryCombobox
                    ariaLabel={t('Project')}
                    placeholder={t('Search projects')}
                    emptyText={t('No projects match')}
                    options={projectOptions}
                    value={draft.projectId}
                    invalid={Boolean(errors.project_id)}
                    onChange={(value) =>
                        onChange({
                            ...draft,
                            projectId: value,
                            taskId: null,
                            newTaskTitle: null,
                        })
                    }
                />
            </Cell>
            <Cell>
                <EntryCombobox
                    ariaLabel={t('Task')}
                    placeholder={t('Search tasks')}
                    emptyText={t('No tasks match')}
                    options={taskOptions}
                    value={taskValue}
                    disabled={project === null}
                    invalid={Boolean(errors.task_id ?? errors.new_task_title)}
                    createLabel={(search) =>
                        t('Create one-off task "{{title}}"', { title: search })
                    }
                    onCreate={(label) =>
                        onChange({
                            ...draft,
                            taskId: null,
                            newTaskTitle: label,
                        })
                    }
                    onChange={(value) =>
                        onChange({
                            ...draft,
                            taskId: value?.startsWith('new:') ? null : value,
                            newTaskTitle: null,
                        })
                    }
                />
            </Cell>
            <Cell>
                <Input
                    value={draft.reason}
                    maxLength={500}
                    onChange={(event) =>
                        onChange({ ...draft, reason: event.target.value })
                    }
                    placeholder={t('Reason (required)')}
                    className="h-10"
                    aria-label={t('Reason')}
                    aria-invalid={Boolean(errors.reason)}
                    aria-describedby={
                        errors.reason === undefined
                            ? undefined
                            : INTERVAL_ERRORS_ID
                    }
                />
            </Cell>
            <Cell>
                <div className="flex items-center justify-end gap-1">
                    {copyAbove !== undefined && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={copyAbove}
                            disabled={processing}
                            aria-label={t(
                                'Copy project and task from the interval above',
                            )}
                            title={t('Copy project and task from above')}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <ArrowUpIcon className="size-4" />
                        </Button>
                    )}
                    {copyBelow !== undefined && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={copyBelow}
                            disabled={processing}
                            aria-label={t(
                                'Copy project and task from the interval below',
                            )}
                            title={t('Copy project and task from below')}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <ArrowDownIcon className="size-4" />
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={onCancel}
                        disabled={processing}
                        aria-label={isAddRow ? t('Clear') : t('Cancel edit')}
                        className="text-muted-foreground hover:text-foreground"
                    >
                        <XIcon className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={onConfirm}
                        disabled={processing}
                        aria-busy={processing}
                        aria-label={
                            isAddRow ? t('Add interval') : t('Save changes')
                        }
                        className="bg-accent text-brand hover:bg-accent/70"
                    >
                        <CheckIcon className="size-4" />
                    </Button>
                </div>
            </Cell>
        </Row>
    );
}
