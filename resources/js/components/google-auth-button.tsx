import { Button } from '@/components/ui/button';
import GoogleIcon from '@/icons/google';
import { redirect } from '@/routes/auth/google';

type Props = {
    readonly intent: 'login' | 'register';
};

export default function GoogleAuthButton({ intent }: Props) {
    return (
        <Button
            variant="outline"
            className="h-12 w-full border-slate-300 bg-white text-[#1e2230] [box-shadow:0px_1px_2px_0px_rgba(15,23,42,0.05)]! hover:bg-slate-50 hover:text-[#1e2230] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700 dark:hover:text-slate-100"
            asChild
        >
            <a href={redirect.url({ query: { intent } })}>
                <GoogleIcon className="size-5" />
                <span className="hidden sm:inline">Continue with Google</span>
            </a>
        </Button>
    );
}
