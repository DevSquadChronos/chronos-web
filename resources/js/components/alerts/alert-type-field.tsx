import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { AlertFormOptions, AlertTypeValue } from '@/types/alerts';

type Props = {
    readonly value: AlertTypeValue;
    readonly options: AlertFormOptions['types'];
    readonly onChange: (type: AlertTypeValue) => void;
};

export default function AlertTypeField({ value, options, onChange }: Props) {
    const { t } = useTranslation();
    const idPrefix = useId();

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm font-medium text-foreground">
                {t('Type')}
            </legend>
            {options.map((option) => (
                <label
                    key={option.value}
                    htmlFor={`${idPrefix}-${option.value}`}
                    className={cn(
                        'flex cursor-pointer items-start gap-3 rounded-xl border border-border px-3.5 py-3 transition-colors hover:bg-accent/60 has-focus-visible:ring-2 has-focus-visible:ring-ring',
                        value === option.value && 'border-brand bg-brand/5',
                    )}
                >
                    <input
                        id={`${idPrefix}-${option.value}`}
                        type="radio"
                        name="alert-type"
                        value={option.value}
                        checked={value === option.value}
                        onChange={() => onChange(option.value)}
                        className="mt-0.5 size-4 shrink-0 accent-brand"
                    />
                    <span className="flex min-w-0 flex-col gap-0.5">
                        <span className="text-sm/5 font-semibold text-foreground">
                            {option.label}
                        </span>
                        <span className="text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                            {option.description}
                        </span>
                    </span>
                </label>
            ))}
        </fieldset>
    );
}
