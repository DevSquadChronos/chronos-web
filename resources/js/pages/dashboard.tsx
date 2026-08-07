import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { dashboard } from '@/routes';

declare global {
    var Chart: any;
}

interface RegistrationMonth {
    month: string;
    total: number;
}

interface Props {
    readonly registrationsByMonth: RegistrationMonth[];
    readonly inactiveCount: number;
    readonly unverifiedCount: number;
}

function useChartJs(ready: boolean) {
    const [loaded, setLoaded] = useState(
        () => typeof globalThis.window !== 'undefined' && !!globalThis.Chart,
    );

    useEffect(() => {
        if (!ready || loaded) {
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
        script.onload = () => setLoaded(true);
        document.head.appendChild(script);

        return () => {
            if (document.head.contains(script)) {
                script.remove();
            }
        };
    }, [ready, loaded]);

    return loaded;
}

function StatCard({
    label,
    value,
    color,
}: {
    readonly label: string;
    readonly value: number;
    readonly color: string;
}) {
    return (
        <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-xl border p-6">
            <p className="text-sm text-base-content/60">{label}</p>
            <p className={`mt-1 text-3xl font-semibold ${color}`}>{value}</p>
        </div>
    );
}

export default function Dashboard({
    registrationsByMonth,
    inactiveCount,
    unverifiedCount,
}: Props) {
    const chartRef = useRef<HTMLCanvasElement>(null);
    const chartInstance = useRef<{ destroy(): void } | null>(null);
    const chartLoaded = useChartJs(true);

    useEffect(() => {
        if (!chartLoaded || !chartRef.current) {
            return;
        }

        chartInstance.current?.destroy();

        chartInstance.current = new globalThis.Chart(chartRef.current, {
            type: 'bar',
            data: {
                labels: registrationsByMonth.map((r) => r.month),
                datasets: [
                    {
                        label: 'Registrations',
                        data: registrationsByMonth.map((r) => r.total),
                        backgroundColor: 'rgba(99, 102, 241, 0.7)',
                        borderColor: 'rgba(99, 102, 241, 1)',
                        borderWidth: 1,
                        borderRadius: 4,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    title: { display: false },
                },
                scales: {
                    y: { beginAtZero: true, ticks: { stepSize: 1 } },
                },
            },
        });

        return () => {
            chartInstance.current?.destroy();
        };
    }, [chartLoaded, registrationsByMonth]);

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4">
                <div className="grid gap-4 md:grid-cols-2">
                    <StatCard
                        label="Inactive users"
                        value={inactiveCount}
                        color="text-warning"
                    />
                    <StatCard
                        label="Unverified email"
                        value={unverifiedCount}
                        color="text-error"
                    />
                </div>

                <div className="border-sidebar-border/70 dark:border-sidebar-border rounded-xl border p-6">
                    <h2 className="mb-4 text-sm font-medium text-base-content/60">
                        Registrations per month — last 3 years
                    </h2>
                    {chartLoaded ? (
                        <div className="relative h-72 w-full">
                            <canvas ref={chartRef} />
                        </div>
                    ) : (
                        <div className="flex h-72 animate-pulse items-center justify-center rounded-lg bg-base-200">
                            <span className="text-sm text-base-content/40">
                                Loading Chart.js…
                            </span>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
