import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import TimeByProjectAllBars from '@/components/dashboard/admin/time-by-project-all-bars';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import type { TimeByProjectPayload } from '@/types/admin-dashboard';

type PageProps = {
    timeByProjectAll?: TimeByProjectPayload;
};

export default function TimeByProjectAllDialog() {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const { timeByProjectAll } = usePage<PageProps>().props;

    function handleOpenChange(nextOpen: boolean) {
        setOpen(nextOpen);

        if (nextOpen) {
            setLoading(true);
            router.reload({
                only: ['timeByProjectAll'],
                onFinish: () => setLoading(false),
            });
        }
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="link" size="sm">
                    {t('dashboard.timeByProject.viewAll')}
                </Button>
            </DialogTrigger>

            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('dashboard.timeByProject.allProjects')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('dashboard.admin.allProjectsDescription')}
                    </DialogDescription>
                </DialogHeader>

                {loading || !timeByProjectAll ? (
                    <div className="flex flex-col gap-2">
                        {Array.from({ length: 5 }, (_, index) => (
                            <Skeleton key={index} className="h-8 w-full" />
                        ))}
                    </div>
                ) : timeByProjectAll.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('dashboard.admin.noHours')}
                    </p>
                ) : (
                    <div className="max-h-96 overflow-y-auto pr-4">
                        <TimeByProjectAllBars data={timeByProjectAll} />
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
