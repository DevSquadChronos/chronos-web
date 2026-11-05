import { DataTableSkeleton } from '@/components/dashboard/section-card';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import { MANUAL_TIME_FRAME_CLASSES } from '@/lib/manual-time';

export default function ManualTimeSkeleton() {
    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title="Manual hours by person"
                description="Time added or extended by hand, as a share of tracked time."
            />
            <div className={MANUAL_TIME_FRAME_CLASSES}>
                <DataTableSkeleton />
            </div>
        </section>
    );
}
