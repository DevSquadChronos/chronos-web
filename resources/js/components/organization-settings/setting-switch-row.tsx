import type { ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';

type Props = {
    readonly id: string;
    readonly label: ReactNode;
    readonly description: ReactNode;
    readonly checked: boolean;
    readonly onCheckedChange: (checked: boolean) => void;
    readonly disabled?: boolean;
    readonly ariaDescribedBy?: string;
    /** Id placed on the description paragraph, for aria-describedby on the switch. */
    readonly descriptionId?: string;
    /** Extra classes on the row, for example `border-t pt-4`. */
    readonly className?: string;
    /** Classes of the label and description wrapper. */
    readonly textClassName?: string;
};

export default function SettingSwitchRow({
    id,
    label,
    description,
    checked,
    onCheckedChange,
    disabled,
    ariaDescribedBy,
    descriptionId,
    className,
    textClassName = 'space-y-0.5',
}: Props) {
    return (
        <div
            className={cn('flex items-start justify-between gap-4', className)}
        >
            <div className={textClassName}>
                <Label htmlFor={id}>{label}</Label>
                <p id={descriptionId} className="text-sm text-muted-foreground">
                    {description}
                </p>
            </div>
            <Switch
                id={id}
                checked={checked}
                disabled={disabled}
                aria-describedby={ariaDescribedBy}
                onCheckedChange={onCheckedChange}
            />
        </div>
    );
}
