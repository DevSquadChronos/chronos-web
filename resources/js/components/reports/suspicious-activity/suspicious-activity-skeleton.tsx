import {
    ChartSkeleton,
    DataTableSkeleton,
    SkeletonBlock,
} from '@/components/dashboard/section-card';
import { SUSPICIOUS_ACTIVITY_FRAME_CLASSES } from '@/components/reports/suspicious-activity/patterns';

export default function SuspiciousActivitySkeleton() {
    return (
        <div className="flex flex-col gap-8" aria-busy="true">
            <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2">
                <SkeletonBlock className="h-[120px] rounded-2xl" />
                <SkeletonBlock className="h-[120px] rounded-2xl" />
            </div>
            <div className={`${SUSPICIOUS_ACTIVITY_FRAME_CLASSES} p-6`}>
                <ChartSkeleton />
            </div>
            <div className={SUSPICIOUS_ACTIVITY_FRAME_CLASSES}>
                <DataTableSkeleton />
            </div>
        </div>
    );
}
