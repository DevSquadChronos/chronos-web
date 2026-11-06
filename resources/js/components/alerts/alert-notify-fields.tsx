import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { AlertFormOptions, AlertRecipientValue } from '@/types/alerts';

type Props = {
    readonly value: AlertRecipientValue[];
    readonly options: AlertFormOptions['recipients'];
    readonly error?: string;
    readonly onChange: (recipients: AlertRecipientValue[]) => void;
};

export default function AlertNotifyFields({
    value,
    options,
    error,
    onChange,
}: Props) {
    const toggle = (recipient: AlertRecipientValue, checked: boolean) =>
        onChange(
            checked
                ? [...value, recipient]
                : value.filter((selected) => selected !== recipient),
        );

    return (
        <div className="grid gap-2">
            <div className="grid gap-3">
                {options.map((option) => (
                    <Label
                        key={option.value}
                        className="flex cursor-pointer items-start gap-3 font-normal"
                    >
                        <Checkbox
                            className="mt-0.5"
                            checked={value.includes(option.value)}
                            onCheckedChange={(checked) =>
                                toggle(option.value, checked === true)
                            }
                            aria-invalid={Boolean(error)}
                        />
                        <span className="flex flex-col gap-0.5">
                            <span className="text-sm/5 font-semibold text-foreground">
                                {option.label}
                            </span>
                            <span className="text-[13px]/[18px] font-medium text-muted-foreground">
                                {option.description}
                            </span>
                        </span>
                    </Label>
                ))}
            </div>
            <InputError message={error} />
        </div>
    );
}
