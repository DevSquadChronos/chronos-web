import { Skeleton } from '@/components/ui/skeleton';

const ROWS = ['first', 'second', 'third', 'fourth'] as const;

export default function TodaySkeleton() {
    return (
        <div className="flex flex-col" aria-hidden="true">
            {ROWS.map((row) => (
                <div
                    key={row}
                    className="grid grid-cols-1 gap-3 border-t border-border py-4 first:border-t-0 @min-[640px]:grid-cols-[13.75rem_minmax(0,1fr)] @min-[640px]:items-center @min-[640px]:gap-6"
                >
                    <div className="flex items-center gap-3">
                        <Skeleton className="size-10 rounded-full" />
                        <div className="flex flex-col gap-1.5">
                            <Skeleton className="h-3.5 w-28" />
                            <Skeleton className="h-3 w-20" />
                        </div>
                    </div>
                    <div className="flex flex-col gap-2">
                        <Skeleton className="h-4 w-2/3" />
                        <Skeleton className="h-5 w-full" />
                    </div>
                </div>
            ))}
        </div>
    );
}
