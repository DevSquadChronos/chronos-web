import { Button } from '@/components/ui/button';
import { redirect } from '@/routes/auth/google';

type Props = {
    readonly intent: 'login' | 'register';
};

export default function GoogleAuthButton({ intent }: Props) {
    return (
        <div className="grid gap-2">
            <div className="relative">
                <div className="absolute inset-0 flex items-center">
                    <span className="w-full border-t" />
                </div>
                <div className="relative flex justify-center text-xs uppercase">
                    <span className="bg-background px-2 text-muted-foreground">
                        or
                    </span>
                </div>
            </div>

            <Button variant="outline" className="w-full" asChild>
                <a href={redirect.url({ query: { intent } })}>
                    Continue with Google
                </a>
            </Button>

            <p className="text-center text-xs text-muted-foreground">
                We use your Google name and email to create or access your
                account.
            </p>
        </div>
    );
}
