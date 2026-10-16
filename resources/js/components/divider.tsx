import { cn } from '@/lib/utils';

export default function Divider({
    className,
}: {
    readonly className?: string;
}) {
    return (
        <div
            className={cn(
                'flex items-center gap-3 font-brand-mono text-[11px] tracking-[.04em] text-auth-text-3 uppercase',
                className,
            )}
        >
            <div className="h-px flex-1 bg-auth-border-soft" />
            <span>or</span>
            <div className="h-px flex-1 bg-auth-border-soft" />
        </div>
    );
}
