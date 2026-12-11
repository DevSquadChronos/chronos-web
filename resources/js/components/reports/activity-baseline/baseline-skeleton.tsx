import { DataTableSkeleton } from '@/components/dashboard/section-card';
import { Skeleton } from '@/components/ui/skeleton';

export default function BaselineSkeleton() {
    return (
        <div className="flex flex-col gap-4" aria-busy="true">
            <div className="flex flex-col gap-2">
                <Skeleton className="h-5 w-64" />
                <Skeleton className="h-3 w-full max-w-xl" />
            </div>
            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <DataTableSkeleton />
            </div>
        </div>
    );
}
