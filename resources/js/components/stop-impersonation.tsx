import { useForm, usePage } from '@inertiajs/react';
import { UserX } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { destroy } from '@/routes/impersonation';

export function StopImpersonation() {
    const impersonating = usePage().props.impersonating;
    const { submit, processing } = useForm();

    if (!impersonating) {
        return null;
    }

    function stop() {
        submit('delete', destroy.url());
    }

    return (
        <div className="bg-warning text-warning-foreground flex items-center justify-center gap-3 px-4 py-2 text-sm font-medium">
            <UserX className="h-4 w-4 shrink-0" />
            <span>You are impersonating another user.</span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={stop}
                disabled={processing}
            >
                Stop impersonating
            </Button>
        </div>
    );
}
