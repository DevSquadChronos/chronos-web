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
            className="group flex flex-col gap-2 rounded-lg focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400"
        >
            <div className="aspect-[16/10] overflow-hidden rounded-lg bg-slate-50 ring-1 ring-slate-200 ring-inset dark:bg-slate-800 dark:ring-slate-700">
                {thumbnailUrl === null ? (
                    <div className="flex size-full items-center justify-center text-slate-400 dark:text-slate-500">
                        <ImageOff className="size-5" />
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
            {children}
        </Link>
    );
}
