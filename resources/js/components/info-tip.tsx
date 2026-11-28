import { Info } from 'lucide-react';
import { useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

type Props = {
    readonly label: string;
    readonly children: string;
    readonly className?: string;
};

export default function InfoTip({ label, children, className }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Tooltip open={open} onOpenChange={setOpen}>
            <TooltipTrigger asChild>
                <button
                    type="button"
                    aria-label={label}
                    onClick={(event) => {
                        event.preventDefault();
                        setOpen(true);
                    }}
                    className={cn(
                        'inline-flex size-6 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                        className,
                    )}
                >
                    <Info aria-hidden="true" className="size-4" />
                </button>
            </TooltipTrigger>
            <TooltipContent collisionPadding={8}>{children}</TooltipContent>
        </Tooltip>
    );
}
