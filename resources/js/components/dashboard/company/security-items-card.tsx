import { InfiniteScroll, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Activity, GitBranch, Terminal, Usb } from 'lucide-react';
import {
    SectionCardHeader,
    SkeletonBlock,
} from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent } from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDashboardDuration, SECTION_CARD_CLASSES } from '@/lib/dashboard';
import type {
    CompanyDashboardPageProps,
    SecurityItem,
    SecurityItemPattern,
} from '@/types/company-dashboard';

const PATTERN_ICONS: Record<SecurityItemPattern, LucideIcon> = {
    external_device: Usb,
    suspicious_command: Terminal,
    artificial_activity: Activity,
    git_remote_changed: GitBranch,
};

function formatStartedAt(startedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(startedAt));
}

function SecurityItemSkeletonRow() {
    return (
        <div className="flex items-center gap-3">
            <SkeletonBlock className="size-9 shrink-0 rounded-full" />
            <SkeletonBlock className="h-4 flex-1" />
            <SkeletonBlock className="h-3 w-20 shrink-0" />
        </div>
    );
}

const INPUT_TYPE_LABELS: Record<string, string> = {
    mouse: 'Mouse',
    keyboard: 'Keyboard',
    mouse_and_keyboard: 'Mouse and keyboard',
};

const GIT_ACTION_LABELS: Record<string, string> = {
    added: 'Added',
    changed: 'Changed',
    removed: 'Removed',
};

function formatTooltipMoment(startedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(startedAt));
}

function detailText(
    details: SecurityItem['details'],
    key: string,
): string | null {
    const value = details[key];

    return value === null || value === undefined || value === ''
        ? null
        : String(value);
}

/**
 * The tooltip lines of an item, label and value, leaving out what wasn't reported.
 */
function detailLines(
    item: SecurityItem,
    timezone: string,
): { label: string; value: string; mono?: boolean }[] {
    const text = (key: string) => detailText(item.details, key);
    const duration = item.details.durationSeconds;
    const inputType = text('inputType');
    const gitAction = text('gitAction');

    const patternLines = {
        external_device: [
            { label: 'Device', value: text('deviceName') },
            { label: 'Type', value: text('deviceType') },
        ],
        suspicious_command: [
            { label: 'Command', value: text('command'), mono: true },
        ],
        artificial_activity: [
            {
                label: 'Started',
                value: formatTooltipMoment(item.startedAt, timezone),
            },
            {
                label: 'Duration',
                value:
                    typeof duration === 'number'
                        ? formatDashboardDuration(duration)
                        : null,
            },
            {
                label: 'Input',
                value:
                    inputType === null
                        ? null
                        : (INPUT_TYPE_LABELS[inputType] ?? inputType),
            },
        ],
        git_remote_changed: [
            { label: 'Repository', value: text('repository'), mono: true },
            { label: 'Remote', value: text('remoteName') },
            {
                label: 'Action',
                value:
                    gitAction === null
                        ? null
                        : (GIT_ACTION_LABELS[gitAction] ?? gitAction),
            },
            { label: 'URL', value: text('url'), mono: true },
            { label: 'Previous URL', value: text('previousUrl'), mono: true },
        ],
    }[item.pattern];

    return [
        {
            label: 'When',
            value: formatTooltipMoment(item.startedAt, timezone),
        },
        { label: 'Computer', value: item.computerName },
        ...patternLines,
        {
            label: 'Fired',
            value: item.occurrences > 1 ? `${item.occurrences} times` : null,
        },
    ].filter(
        (line): line is { label: string; value: string; mono?: boolean } =>
            line.value !== null && line.value !== '',
    );
}

function SecurityItemRow({
    item,
    timezone,
}: {
    readonly item: SecurityItem;
    readonly timezone: string;
}) {
    const Icon = PATTERN_ICONS[item.pattern];

    return (
        <li>
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        className="flex w-full items-center gap-3 rounded-md text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <Icon className="size-4" aria-hidden="true" />
                        </span>
                        <span className="min-w-0 flex-1 truncate text-sm text-foreground">
                            <span className="font-semibold">{item.name}</span>{' '}
                            {item.action}
                        </span>
                        <time
                            dateTime={item.startedAt}
                            className="shrink-0 text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            {formatStartedAt(item.startedAt, timezone)}
                        </time>
                    </button>
                </TooltipTrigger>
                <TooltipContent side="top" align="start" className="text-left">
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        {detailLines(item, timezone).map((line) => (
                            <div key={line.label} className="contents">
                                <dt className="font-semibold">{line.label}</dt>
                                <dd
                                    className={
                                        line.mono
                                            ? 'line-clamp-4 font-mono break-all'
                                            : 'break-words'
                                    }
                                >
                                    {line.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </TooltipContent>
            </Tooltip>
        </li>
    );
}

function SecurityItemRows() {
    const { securityItems, timezone } =
        usePage<CompanyDashboardPageProps>().props;

    if (securityItems === undefined) {
        return null;
    }

    if (securityItems.data.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No security items in this period.
            </p>
        );
    }

    return (
        <InfiniteScroll
            data="securityItems"
            buffer={0}
            as="ul"
            className="flex flex-col gap-4"
            loading={
                <div className="mt-4">
                    <SecurityItemSkeletonRow />
                </div>
            }
        >
            {securityItems.data.map((item) => (
                <SecurityItemRow
                    key={item.id}
                    item={item}
                    timezone={timezone}
                />
            ))}
        </InfiniteScroll>
    );
}

export default function SecurityItemsCard() {
    const { securityItems } = usePage<CompanyDashboardPageProps>().props;

    return (
        <Card className={SECTION_CARD_CLASSES}>
            <SectionCardHeader
                title="Needs attention"
                subtitle={
                    securityItems === undefined
                        ? 'Open security items'
                        : `Open security items · ${securityItems.total}`
                }
            />
            <CardContent className="px-0">
                <div className="max-h-96 overflow-y-auto pr-4">
                    <DashboardWidget
                        slot="securityItems"
                        fallback={
                            <div className="flex flex-col gap-4">
                                {['first', 'second', 'third', 'fourth'].map(
                                    (row) => (
                                        <SecurityItemSkeletonRow
                                            key={`security-item-${row}`}
                                        />
                                    ),
                                )}
                            </div>
                        }
                    >
                        <SecurityItemRows />
                    </DashboardWidget>
                </div>
            </CardContent>
        </Card>
    );
}
