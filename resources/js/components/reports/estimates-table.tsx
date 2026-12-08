import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { DEFAULT_LOCALE_TAG, formatDuration, useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import type {
    EstimateGroup,
    EstimateRow,
    EstimatesTotal,
} from '@/types/reports';

export const GROUP_LABEL_KEYS: Readonly<Record<EstimateGroup, string>> = {
    sprint: 'Sprint',
    epic: 'Epic',
    task: 'Task',
};

/** Lowercase group names, used inside sentences such as "By sprint". */
export const GROUP_NOUN_KEYS: Readonly<Record<EstimateGroup, string>> = {
    sprint: 'sprint',
    epic: 'epic',
    task: 'task',
};

export function formatHours(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatDuration(
        Math.round(Math.abs(seconds) / 60) * 60,
        locale,
        'full',
    );
}

function formatDifference(seconds: number, locale: string): string {
    if (Math.round(seconds / 60) === 0) {
        return formatHours(0, locale);
    }

    return `${seconds < 0 ? '−' : '+'}${formatHours(seconds, locale)}`;
}

function AccuracyBadge({ row }: { readonly row: EstimateRow }) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    if (row.accuracy === 'on_plan') {
        return <Badge variant="green">{t('On plan')}</Badge>;
    }

    return row.accuracy === 'over' ? (
        <Badge variant="amber">
            {t('{{percent}} over', {
                percent: formatPercentage(row.deviation, locale),
            })}
        </Badge>
    ) : (
        <Badge variant="cyan">
            {t('{{percent}} under', {
                percent: formatPercentage(-row.deviation, locale),
            })}
        </Badge>
    );
}

type Props = {
    readonly group: EstimateGroup;
    readonly rows: EstimateRow[];
    readonly total: EstimatesTotal;
};

export default function EstimatesTable({ group, rows, total }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const isTask = group === 'task';
    const numeric = 'text-right font-mono tabular-nums';
    const noneLabelKey = group === 'sprint' ? 'No sprint' : 'No epic';

    return (
        <Table className="min-w-[760px]">
            <TableHeader>
                <TableRow>
                    <TableHead>{t(GROUP_LABEL_KEYS[group])}</TableHead>
                    <TableHead className={isTask ? undefined : 'text-right'}>
                        {isTask ? t('Project') : t('Tasks')}
                    </TableHead>
                    <TableHead className="text-right">{t('Points')}</TableHead>
                    <TableHead className="text-right">
                        {t('Estimated')}
                    </TableHead>
                    <TableHead className="text-right">{t('Tracked')}</TableHead>
                    <TableHead className="text-right">
                        {t('Difference')}
                    </TableHead>
                    <TableHead>{t('Accuracy')}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.key || `none-${group}`}>
                        <TableCell className="font-medium text-foreground">
                            {row.taskKey !== null && (
                                <span className="mr-2 font-mono text-xs text-muted-foreground">
                                    {row.taskKey}
                                </span>
                            )}
                            {row.key === '' ? t(noneLabelKey) : row.label}
                        </TableCell>
                        <TableCell className={isTask ? undefined : numeric}>
                            {isTask ? row.project?.name : number(row.taskCount)}
                        </TableCell>
                        <TableCell className={numeric}>
                            {number(row.points)}
                        </TableCell>
                        <TableCell className={numeric}>
                            {formatHours(row.estimatedSeconds, locale)}
                        </TableCell>
                        <TableCell
                            className={`${numeric} font-semibold text-foreground`}
                        >
                            {formatHours(row.trackedSeconds, locale)}
                        </TableCell>
                        <TableCell className={numeric}>
                            {formatDifference(row.differenceSeconds, locale)}
                        </TableCell>
                        <TableCell>
                            <AccuracyBadge row={row} />
                        </TableCell>
                    </TableRow>
                ))}
                <TableRow className="font-semibold text-foreground">
                    <TableCell>{t('Total')}</TableCell>
                    <TableCell className={isTask ? undefined : numeric}>
                        {isTask ? '' : number(total.taskCount)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {number(total.points)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {formatHours(total.estimatedSeconds, locale)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {formatHours(total.trackedSeconds, locale)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {formatDifference(total.differenceSeconds, locale)}
                    </TableCell>
                    <TableCell>
                        {t('{{percent}} of estimate', {
                            percent: formatPercentage(
                                total.percentOfEstimate,
                                locale,
                            ),
                        })}
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    );
}
