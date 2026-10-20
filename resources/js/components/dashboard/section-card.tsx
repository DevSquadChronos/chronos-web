import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { cn } from '@/lib/utils';

type Props = {
    readonly title?: string;
    readonly subtitle?: ReactNode;
    readonly meta?: string;
    readonly action?: ReactNode;
    readonly slot: string;
    readonly fallback?: ReactNode;
    readonly children: ReactNode;
};

type SectionLinkProps = Pick<
    InertiaLinkProps,
    'href' | 'method' | 'data' | 'as'
> & {
    readonly children: ReactNode;
};

export function SectionLink({
    href,
    method,
    data,
    as,
    children,
}: Readonly<SectionLinkProps>) {
    return (
        <Link
            href={href}
            method={method}
            data={data}
            as={as}
            className="inline-flex shrink-0 items-center gap-1.5 rounded-full px-1.5 text-[13px]/[18px] font-semibold text-brand transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            {children}
            <ArrowRight className="size-4" aria-hidden="true" />
        </Link>
    );
}

function SkeletonBlock({ className }: { readonly className: string }) {
    return (
        <div
            aria-hidden="true"
            className={cn(
                'relative overflow-hidden rounded-[6px] bg-muted',
                className,
            )}
        >
            <div className="absolute inset-0 animate-shimmer bg-[linear-gradient(90deg,transparent,rgb(255_255_255/0.55),transparent)] bg-size-[200%_100%] motion-reduce:animate-none dark:opacity-20" />
        </div>
    );
}

export function TextSkeleton() {
    return (
        <div className="flex flex-col gap-2" role="status" aria-label="Loading">
            <SkeletonBlock className="h-3 w-[72%]" />
            <SkeletonBlock className="h-3 w-[60%]" />
            <SkeletonBlock className="h-3 w-[56%]" />
        </div>
    );
}

const TIMELINE_TICKS = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];

export function TimelineSkeleton() {
    return (
        <div className="flex flex-col gap-2" role="status" aria-label="Loading">
            <SkeletonBlock className="h-6 w-full rounded-lg" />
            <div className="flex justify-between">
                {TIMELINE_TICKS.map((tick) => (
                    <SkeletonBlock key={tick} className="h-2 w-7" />
                ))}
            </div>
        </div>
    );
}

const TILES = ['a', 'b', 'c', 'd', 'e', 'f'];

export function TileGridSkeleton() {
    return (
        <div
            className="grid grid-cols-[repeat(auto-fill,minmax(180px,1fr))] gap-4"
            role="status"
            aria-label="Loading"
        >
            {TILES.map((tile) => (
                <div
                    key={tile}
                    className="overflow-hidden rounded-2xl border border-border"
                >
                    <SkeletonBlock className="aspect-[16/10] rounded-none" />
                    <div className="border-t border-divider px-4 py-3">
                        <SkeletonBlock className="h-3 w-12" />
                    </div>
                </div>
            ))}
        </div>
    );
}

export function ChartSkeleton() {
    return (
        <div className="flex flex-col gap-4" role="status" aria-label="Loading">
            <SkeletonBlock className="h-3 w-[30%]" />
            <SkeletonBlock className="h-45 w-full" />
        </div>
    );
}

const TABLE_ROWS = ['a', 'b', 'c', 'd'];

export function TableSkeleton() {
    return (
        <div className="flex flex-col gap-2" role="status" aria-label="Loading">
            <SkeletonBlock className="h-11 w-full rounded-lg" />
            {TABLE_ROWS.map((row) => (
                <SkeletonBlock key={row} className="h-8 w-full" />
            ))}
        </div>
    );
}

const TABLE_ROW_SKELETONS = ['a', 'b', 'c', 'd', 'e'];

export function TableRowsSkeleton() {
    return (
        <div className="flex flex-col" role="status" aria-label="Loading">
            {TABLE_ROW_SKELETONS.map((row) => (
                <div
                    key={row}
                    className="flex min-h-[52px] items-center gap-3 px-6 not-last:border-b not-last:border-divider"
                >
                    <SkeletonBlock className="size-7 shrink-0 rounded-full" />
                    <SkeletonBlock className="h-3 w-[24%]" />
                    <SkeletonBlock className="ml-auto h-3 w-[48%]" />
                </div>
            ))}
        </div>
    );
}

export function SectionCardHeader({
    title,
    subtitle,
    meta,
    action,
}: Readonly<Pick<Props, 'subtitle' | 'meta' | 'action'> & { title: string }>) {
    return (
        <CardHeader className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-0 pb-4">
            <div className="flex min-w-0 flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    {title}
                </h2>
                {subtitle === undefined ? null : (
                    <div className="text-sm/5 font-medium text-muted-foreground">
                        {subtitle}
                    </div>
                )}
                {meta === undefined ? null : (
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {meta}
                    </p>
                )}
            </div>
            {action === undefined ? null : (
                <div className="flex items-center gap-2">{action}</div>
            )}
        </CardHeader>
    );
}

export default function SectionCard({
    title,
    subtitle,
    meta,
    action,
    slot,
    fallback = <TextSkeleton />,
    children,
}: Props) {
    return (
        <Card className={SECTION_CARD_CLASSES}>
            {title === undefined ? null : (
                <SectionCardHeader
                    title={title}
                    subtitle={subtitle}
                    meta={meta}
                    action={action}
                />
            )}

            <CardContent className="flex flex-1 flex-col px-0">
                <DashboardWidget slot={slot} fallback={fallback}>
                    {children}
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
