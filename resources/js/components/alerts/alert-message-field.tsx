import { RotateCcw } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { appendVariable, MESSAGE_MAX } from '@/lib/alerts';

type Props = {
    readonly id?: string;
    readonly label?: string;
    readonly value: string;
    readonly variables: string[];
    readonly error?: string;
    readonly onChange: (message: string) => void;
    readonly onReset: () => void;
};

export default function AlertMessageField({
    id = 'alert-message',
    label,
    value,
    variables,
    error,
    onChange,
    onReset,
}: Props) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label ?? t('alerts.message.label')}</Label>
            <Textarea
                id={id}
                value={value}
                maxLength={MESSAGE_MAX}
                onChange={(event) => onChange(event.target.value)}
                className="h-24 resize-none"
                aria-invalid={Boolean(error)}
                aria-describedby={`${id}-count`}
            />
            <div className="flex items-start gap-3">
                <InputError message={error} />
                <p
                    id={`${id}-count`}
                    className="ms-auto text-[13px]/[18px] font-medium text-muted-foreground tabular-nums"
                >
                    {`${value.length}/${MESSAGE_MAX}`}
                </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <span className="me-1 text-[13px]/[18px] font-medium text-muted-foreground">
                    {t('alerts.message.insert')}
                </span>
                {variables.map((token) => (
                    <Button
                        key={token}
                        type="button"
                        variant="outline-neutral"
                        size="xs"
                        onClick={() => onChange(appendVariable(value, token))}
                    >
                        {token}
                    </Button>
                ))}
                <Button
                    type="button"
                    variant="ghost"
                    size="xs"
                    onClick={onReset}
                >
                    <RotateCcw aria-hidden="true" />
                    {t('alerts.message.resetToDefault')}
                </Button>
            </div>
        </div>
    );
}
