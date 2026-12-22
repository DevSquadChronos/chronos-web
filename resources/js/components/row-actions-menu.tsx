import { MoreHorizontal } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

type Props = {
    /** Already translated screen-reader text for the trigger. */
    readonly label: string;
    readonly children: ReactNode;
    readonly disabled?: boolean;
    /** Set to false to render the trigger without menu content (members table when no action is allowed). */
    readonly showContent?: boolean;
    /** Extra classes for the trigger button (e.g. `text-body`, `shrink-0`). */
    readonly className?: string;
    /** Set to false for rows whose original icon has no explicit `aria-hidden`. */
    readonly iconAriaHidden?: boolean;
};

export default function RowActionsMenu({
    label,
    children,
    disabled,
    showContent = true,
    className,
    iconAriaHidden = true,
}: Props) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    className={className}
                    disabled={disabled}
                >
                    <MoreHorizontal
                        aria-hidden={iconAriaHidden ? 'true' : undefined}
                    />
                    <span className="sr-only">{label}</span>
                </Button>
            </DropdownMenuTrigger>
            {showContent && (
                <DropdownMenuContent align="end">
                    {children}
                </DropdownMenuContent>
            )}
        </DropdownMenu>
    );
}
