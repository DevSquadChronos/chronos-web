import { useForm, usePage } from '@inertiajs/react';
import { UserX } from 'lucide-react';
import admin from '@/routes/admin';

export function StopImpersonation() {
    const impersonating = usePage().props.impersonating;
    const { submit, processing } = useForm();

    if (!impersonating) {
        return null;
    }

    function stop() {
        submit('delete', admin.impersonation.stop.url());
    }

    return (
        <div className="flex items-center justify-center gap-3 bg-warning px-4 py-2 text-sm font-medium text-warning-content">
            <UserX className="h-4 w-4 shrink-0" />
            <span>You are impersonating another user.</span>
            <button
                type="button"
                onClick={stop}
                disabled={processing}
                className="btn border border-warning-content/30 btn-xs btn-warning hover:bg-warning-content/10"
            >
                Stop impersonating
            </button>
        </div>
    );
}
