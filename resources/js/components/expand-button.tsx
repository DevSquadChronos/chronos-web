import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';

export default function ExpandButton({
    panelId,
    expanded,
    label,
    onToggle,
}: {
    readonly panelId: string;
    readonly expanded: boolean;
    readonly label: string;
    readonly onToggle: () => void;
}) {
    return (
        <button
            type="button"
            aria-expanded={expanded}
            aria-controls={panelId}
            aria-label={`${expanded ? 'Collapse' : 'Expand'} ${label}`}
            onClick={onToggle}
            className="flex size-6 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <ChevronRight
                aria-hidden="true"
                className={cn(
                    'size-4 transition-transform motion-reduce:transition-none',
                    expanded && 'rotate-90',
                )}
            />
        </button>
    );
}
