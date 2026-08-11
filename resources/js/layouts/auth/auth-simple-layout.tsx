import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-screen flex-col items-center bg-muted pt-6 sm:justify-center sm:pt-0">
            <Link
                href={home()}
                className="flex flex-col items-center gap-2 font-medium"
            >
                <div className="flex h-9 w-9 items-center justify-center rounded-md">
                    <AppLogoIcon className="size-9 fill-current text-foreground" />
                </div>
                <span className="sr-only">{title}</span>
            </Link>

            <Card className="mt-6 w-full overflow-hidden sm:max-w-md">
                <CardHeader>
                    <div className="text-center">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {description}
                        </p>
                    </div>
                </CardHeader>
                <CardContent>{children}</CardContent>
            </Card>
        </div>
    );
}
