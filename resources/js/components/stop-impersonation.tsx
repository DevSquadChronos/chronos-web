import { useForm, usePage } from '@inertiajs/react';
import { UserX } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { destroy } from '@/routes/impersonation';

export function StopImpersonation() {
    const impersonating = usePage().props.impersonating;
    const { submit, processing } = useForm();
    const { t } = useTranslation();

    if (!impersonating) {
        return null;
    }

    function stop() {
        submit('delete', destroy.url());
    }

    return (
        <div className="flex items-center justify-center gap-3 bg-warning/15 px-4 py-2 text-sm font-medium text-warning">
            <UserX className="h-4 w-4 shrink-0" />
            <span>{t('layout.impersonation.message')}</span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={stop}
                disabled={processing}
            >
                {t('layout.impersonation.stop')}
            </Button>
        </div>
    );
}
