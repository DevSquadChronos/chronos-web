import { cn } from '@/lib/utils';

export default function Divider({
    className,
}: {
    readonly className?: string;
}) {
    return (
        <div
            className={cn(
                'flex items-center gap-3 font-mono text-[11px] tracking-[.04em] text-muted-foreground uppercase',
                className,
            )}
        >
            <div className="h-px flex-1 bg-divider" />
            <span>or</span>
            <div className="h-px flex-1 bg-divider" />
        </div>
    );
}
