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
            className="group flex flex-col overflow-hidden rounded-2xl border border-dash-border bg-dash-surface transition-colors hover:border-dash-border-strong focus-visible:ring-2 focus-visible:ring-dash-focus focus-visible:outline-none"
        >
            <div className="aspect-[16/10] overflow-hidden bg-dash-sunken">
                {thumbnailUrl === null ? (
                    <div className="flex size-full items-center justify-center text-dash-text-3">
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
            <div className="flex flex-col gap-2 border-t border-dash-border-soft px-4 py-3">
                {children}
            </div>
        </Link>
    );
}
