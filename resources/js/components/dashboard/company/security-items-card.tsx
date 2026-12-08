import { InfiniteScroll, usePage } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import type { LucideIcon } from 'lucide-react';
import { Activity, GitBranch, Terminal, Usb } from 'lucide-react';
import { useTranslation } from 'react-i18next';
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
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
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

const PATTERN_ACTION_KEYS: Record<SecurityItemPattern, string> = {
    external_device: 'connected an external device',
    suspicious_command: 'used a suspicious command',
    artificial_activity: 'had artificial activity detected',
    git_remote_changed: 'changed a git remote',
};

type Format = ReturnType<typeof useFormat>;

function SecurityItemSkeletonRow() {
    return (
        <div className="flex items-center gap-3">
            <SkeletonBlock className="size-9 shrink-0 rounded-full" />
            <SkeletonBlock className="h-4 flex-1" />
            <SkeletonBlock className="h-3 w-20 shrink-0" />
        </div>
    );
}

const INPUT_TYPE_KEYS: Record<string, string> = {
    mouse: 'Mouse',
    keyboard: 'Keyboard',
    mouse_and_keyboard: 'Mouse and keyboard',
};

const GIT_ACTION_KEYS: Record<string, string> = {
    added: 'Added',
    changed: 'Changed',
    removed: 'Removed',
};

type DetailLine = { labelKey: string; value: string | null; mono?: boolean };

function formatStartedAt(
    startedAt: string,
    timezone: string,
    { date }: Format,
): string {
    return date(startedAt, {
        timeZone: timezone,
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function formatTooltipMoment(
    startedAt: string,
    timezone: string,
    { date }: Format,
): string {
    return date(startedAt, {
        timeZone: timezone,
        dateStyle: 'medium',
        timeStyle: 'short',
    });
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
 * Translates a reported value when it is a known one, and shows an unknown one as it came.
 */
function labelled(
    keys: Record<string, string>,
    value: string,
    t: TFunction,
): string {
    const key = keys[value];

    return key === undefined ? value : t(key);
}

/**
 * The tooltip lines of an item, label and value, leaving out what wasn't reported.
 */
function detailLines(
    item: SecurityItem,
    timezone: string,
    format: Format,
    t: TFunction,
): (DetailLine & { value: string })[] {
    const text = (key: string) => detailText(item.details, key);
    const duration = item.details.durationSeconds;
    const inputType = text('inputType');
    const gitAction = text('gitAction');

    const patternLines: DetailLine[] = {
        external_device: [
            { labelKey: 'Device', value: text('deviceName') },
            { labelKey: 'Type', value: text('deviceType') },
        ],
        suspicious_command: [
            { labelKey: 'Command', value: text('command'), mono: true },
        ],
        artificial_activity: [
            {
                labelKey: 'Started',
                value: formatTooltipMoment(item.startedAt, timezone, format),
            },
            {
                labelKey: 'Duration',
                value:
                    typeof duration === 'number'
                        ? format.duration(duration)
                        : null,
            },
            {
                labelKey: 'Input',
                value:
                    inputType === null
                        ? null
                        : labelled(INPUT_TYPE_KEYS, inputType, t),
            },
        ],
        git_remote_changed: [
            { labelKey: 'Repository', value: text('repository'), mono: true },
            { labelKey: 'Remote', value: text('remoteName') },
            {
                labelKey: 'Action',
                value:
                    gitAction === null
                        ? null
                        : labelled(GIT_ACTION_KEYS, gitAction, t),
            },
            { labelKey: 'URL', value: text('url'), mono: true },
            {
                labelKey: 'Previous URL',
                value: text('previousUrl'),
                mono: true,
            },
        ],
    }[item.pattern];

    return [
        {
            labelKey: 'When',
            value: formatTooltipMoment(item.startedAt, timezone, format),
        },
        { labelKey: 'Computer', value: item.computerName },
        ...patternLines,
        {
            labelKey: 'Fired',
            value:
                item.occurrences > 1
                    ? t('{{count}} times', { count: item.occurrences })
                    : null,
        },
    ].filter(
        (line): line is DetailLine & { value: string } =>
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
    const { t } = useTranslation();
    const format = useFormat();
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
                            {t(PATTERN_ACTION_KEYS[item.pattern])}
                        </span>
                        <time
                            dateTime={item.startedAt}
                            className="shrink-0 text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            {formatStartedAt(item.startedAt, timezone, format)}
                        </time>
                    </button>
                </TooltipTrigger>
                <TooltipContent side="top" align="start" className="text-left">
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        {detailLines(item, timezone, format, t).map((line) => (
                            <div key={line.labelKey} className="contents">
                                <dt className="font-semibold">
                                    {t(line.labelKey)}
                                </dt>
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
    const { t } = useTranslation();
    const { securityItems, timezone } =
        usePage<CompanyDashboardPageProps>().props;

    if (securityItems === undefined) {
        return null;
    }

    if (securityItems.data.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('No security items in this period.')}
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
    const { t } = useTranslation();
    const { number } = useFormat();
    const { securityItems } = usePage<CompanyDashboardPageProps>().props;

    return (
        <Card className={SECTION_CARD_CLASSES}>
            <SectionCardHeader
                title={t('Needs attention')}
                subtitle={
                    securityItems === undefined
                        ? t('Open security items')
                        : t('Open security items · {{total}}', {
                              total: number(securityItems.total),
                          })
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
