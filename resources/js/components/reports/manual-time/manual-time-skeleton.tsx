import { DataTableSkeleton } from '@/components/dashboard/section-card';
import { MANUAL_TIME_FRAME_CLASSES } from '@/lib/manual-time';

type Props = {
    readonly title: string;
};

export default function ManualTimeSkeleton({ title }: Props) {
    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-base/6 font-bold text-foreground">{title}</h2>
            <div className={MANUAL_TIME_FRAME_CLASSES}>
                <DataTableSkeleton />
            </div>
        </section>
    );
}
