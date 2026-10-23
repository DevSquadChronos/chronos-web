import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AlertsTable from '@/components/alerts/alerts-table';
import { Button } from '@/components/ui/button';
import type { AlertsPageProps } from '@/types/alerts';

export default function Alerts({ alerts, counts }: Readonly<AlertsPageProps>) {
    return (
        <>
            <Head title="Alerts" />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex flex-wrap items-start gap-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                            Alerts
                        </h1>
                        <p className="text-sm/5 font-medium text-pretty text-muted-foreground">
                            {`${counts.active} active · ${counts.paused} paused`}
                        </p>
                    </div>
                    <div className="ms-auto flex items-center gap-2">
                        <Button size="sm">
                            <Plus aria-hidden="true" />
                            New alert
                        </Button>
                    </div>
                </header>

                <AlertsTable alerts={alerts} />
            </div>
        </>
    );
}

Alerts.layout = { fullWidth: true, scene: true };
