import { InfiniteScroll, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Activity, GitBranch, Terminal, Usb } from 'lucide-react';
import {
    SectionCardHeader,
    SkeletonBlock,
} from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent } from '@/components/ui/card';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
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

function SecurityItemRow({
    item,
    timezone,
}: {
    readonly item: SecurityItem;
    readonly timezone: string;
}) {
    const Icon = PATTERN_ICONS[item.pattern];

    return (
        <li className="flex items-center gap-3">
            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon className="size-4" aria-hidden="true" />
            </span>
            <p className="min-w-0 flex-1 truncate text-sm text-foreground">
                <span className="font-semibold">{item.name}</span> {item.action}
            </p>
            <time
                dateTime={item.startedAt}
                className="shrink-0 text-xs font-medium text-muted-foreground tabular-nums"
            >
                {formatStartedAt(item.startedAt, timezone)}
            </time>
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
