import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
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

    let content: ReactNode;

    if (loading || !timeByProjectAll) {
        content = (
            <div className="flex flex-col gap-2">
                {Array.from({ length: 5 }, (_, index) => (
                    <Skeleton key={index} className="h-8 w-full" />
                ))}
            </div>
        );
    } else if (timeByProjectAll.length === 0) {
        content = (
            <p className="text-sm text-muted-foreground">
                {t('No hours tracked yet')}
            </p>
        );
    } else {
        content = (
            <div className="max-h-96 overflow-y-auto pr-4">
                <TimeByProjectAllBars data={timeByProjectAll} />
            </div>
        );
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="link" size="sm">
                    {t('View all')}
                </Button>
            </DialogTrigger>

            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('All projects')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'Time tracked by every project in this period, without grouping.',
                        )}
                    </DialogDescription>
                </DialogHeader>

                {content}
            </DialogContent>
        </Dialog>
    );
}
