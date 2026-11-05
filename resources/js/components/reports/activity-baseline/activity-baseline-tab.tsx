import { usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import DashboardWidget from '@/components/dashboard-widget';
import BaselineSkeleton from '@/components/reports/activity-baseline/baseline-skeleton';
import BaselineTable from '@/components/reports/activity-baseline/baseline-table';
import type { BaselineRow, ReportPersonOptionGroups } from '@/types/reports';

type PageProps = {
    baseline?: BaselineRow[];
    personOptions: ReportPersonOptionGroups;
};

function BaselineContent() {
    const { baseline = [], personOptions } = usePage<PageProps>().props;
    const [selectedId, setSelectedId] = useState<number | null>(null);

    const roles = useMemo(
        () =>
            Object.fromEntries(
                [...personOptions.active, ...personOptions.deactivated].map(
                    (option) => [Number(option.value), option.role],
                ),
            ),
        [personOptions],
    );

    const selected =
        baseline.find((row) => row.userId === selectedId) ?? baseline[0];

    if (baseline.length === 0) {
        return (
            <p className="rounded-2xl border border-dashed border-border px-6 py-12 text-center text-sm font-medium text-muted-foreground">
                No activity for these filters.
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-col gap-0.5">
                <h2 className="text-base/6 font-bold text-foreground">
                    Activity vs. personal baseline
                </h2>
                <p className="max-w-3xl text-[13px]/[18px] font-medium text-muted-foreground">
                    Each person's average activity this period against their own
                    usual level (the 8 weeks before the period). Vs. usual is
                    the gap: 62% against a usual 70% shows as 8% below usual.
                    Select a person to see their days.
                </p>
            </div>
            <BaselineTable
                rows={baseline}
                roles={roles}
                selectedId={selected?.userId ?? null}
                onSelect={setSelectedId}
            />
        </div>
    );
}

export default function ActivityBaselineTab() {
    return (
        <DashboardWidget slot="baseline" fallback={<BaselineSkeleton />}>
            <BaselineContent />
        </DashboardWidget>
    );
}
