import { useRef, useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

type TruncatedTextProps = {
    readonly text: string;
    readonly className?: string;
};

function isOverflowing(element: HTMLElement | null): boolean {
    if (element === null) {
        return false;
    }

    return (
        element.scrollWidth > element.clientWidth ||
        element.scrollHeight > element.clientHeight
    );
}

export default function TruncatedText({
    text,
    className = 'truncate',
}: TruncatedTextProps) {
    const textRef = useRef<HTMLSpanElement>(null);
    const [open, setOpen] = useState(false);

    return (
        <Tooltip
            open={open}
            onOpenChange={(nextOpen) =>
                setOpen(nextOpen && isOverflowing(textRef.current))
            }
        >
            <TooltipTrigger asChild>
                <span ref={textRef} className={cn('block', className)}>
                    {text}
                </span>
            </TooltipTrigger>
            <TooltipContent>{text}</TooltipContent>
        </Tooltip>
    );
}
