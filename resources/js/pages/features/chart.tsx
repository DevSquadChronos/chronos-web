import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';

const LABELS = ['January', 'February', 'March', 'April', 'May', 'June', 'July'];
const DATA = [10, 20, 30, 40, 50, 60, 70];
const BG_COLORS = [
    'rgba(255, 99, 132, 0.6)',
    'rgba(255, 159, 64, 0.6)',
    'rgba(255, 205, 86, 0.6)',
    'rgba(75, 192, 192, 0.6)',
    'rgba(54, 162, 235, 0.6)',
    'rgba(153, 102, 255, 0.6)',
    'rgba(201, 203, 207, 0.6)',
];

declare global {
    var Chart: any;
}

export default function ChartPage() {
    const barRef = useRef<HTMLCanvasElement>(null);
    const pieRef = useRef<HTMLCanvasElement>(null);
    const [showBar, setShowBar] = useState(true);
    const [ready, setReady] = useState(
        () => typeof globalThis.window !== 'undefined' && !!globalThis.Chart,
    );

    useEffect(() => {
        if (ready) {
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
        script.onload = () => setReady(true);
        document.head.appendChild(script);

        return () => {
            if (document.head.contains(script)) {
                script.remove();
            }
        };
    }, []);

    useEffect(() => {
        if (!ready) {
            return;
        }

        const dataset = {
            label: 'Sales',
            data: DATA,
            backgroundColor: BG_COLORS,
            borderWidth: 1,
        };

        const barChart = barRef.current
            ? new globalThis.Chart(barRef.current, {
                  type: 'bar',
                  data: { labels: LABELS, datasets: [dataset] },
                  options: { scales: { y: { beginAtZero: true } } },
              })
            : null;

        const pieChart = pieRef.current
            ? new globalThis.Chart(pieRef.current, {
                  type: 'pie',
                  data: { labels: LABELS, datasets: [dataset] },
              })
            : null;

        return () => {
            barChart?.destroy();
            pieChart?.destroy();
        };
    }, [ready]);

    return (
        <>
            <Head title="Chart" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold">Chart</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Chart.js loaded from CDN.
                        </p>
                    </div>
                    <Button outline onClick={() => setShowBar((v) => !v)}>
                        Switch to {showBar ? 'Pie' : 'Bar'}
                    </Button>
                </div>

                {!ready && (
                    <div className="bg-muted flex h-96 animate-pulse items-center justify-center rounded-lg">
                        <span className="text-muted-foreground text-sm">
                            Loading Chart.js…
                        </span>
                    </div>
                )}

                <div
                    className={`flex justify-center ${ready && showBar ? '' : 'hidden'}`}
                >
                    <canvas ref={barRef} className="max-h-96" />
                </div>

                <div
                    className={`flex justify-center ${ready && !showBar ? '' : 'hidden'}`}
                >
                    <canvas ref={pieRef} className="max-h-96" />
                </div>
            </div>
        </>
    );
}
