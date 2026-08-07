import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-screen flex-col items-center bg-base-200 pt-6 sm:justify-center sm:pt-0 dark:bg-base-300">
            <Link
                href={home()}
                className="flex flex-col items-center gap-2 font-medium"
            >
                <div className="flex h-9 w-9 items-center justify-center rounded-md">
                    <AppLogoIcon className="size-9 fill-current text-[var(--foreground)] dark:text-white" />
                </div>
                <span className="sr-only">{title}</span>
            </Link>

            <div className="mt-6 w-full overflow-hidden bg-base-100 px-6 py-8 shadow-sm sm:max-w-md sm:rounded-lg">
                <div className="mb-6 text-center">
                    <h1 className="text-xl font-medium">{title}</h1>
                    <p className="mt-1 text-sm text-base-content/60">
                        {description}
                    </p>
                </div>
                {children}
            </div>
        </div>
    );
}
