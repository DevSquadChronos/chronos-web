import { Link } from '@inertiajs/react';
import { ImageOff } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    readonly href: string;
    readonly thumbnailUrl: string | null;
    readonly alt: string;
    readonly children: ReactNode;
};

export default function ScreencastCard({
    href,
    thumbnailUrl,
    alt,
    children,
}: Props) {
    return (
        <Link
            href={href}
            className="group flex flex-col overflow-hidden rounded-2xl border border-border bg-card transition-colors hover:border-input focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <div className="aspect-[16/10] overflow-hidden bg-muted">
                {thumbnailUrl === null ? (
                    <div className="flex size-full items-center justify-center text-muted-foreground">
                        <ImageOff className="size-5" aria-hidden="true" />
                    </div>
                ) : (
                    <img
                        src={thumbnailUrl}
                        alt={alt}
                        loading="lazy"
                        className="size-full object-cover object-top-left transition-opacity group-hover:opacity-90"
                    />
                )}
            </div>
            <div className="flex flex-col gap-2 border-t border-divider px-4 py-3">
                {children}
            </div>
        </Link>
    );
}
