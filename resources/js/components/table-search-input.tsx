import { Search } from 'lucide-react';
import { Input } from '@/components/ui/input';

type Props = {
    readonly value: string;
    readonly onChange: (value: string) => void;
    readonly placeholder: string;
    /** Omit when the site has no `aria-label`. */
    readonly ariaLabel?: string;
    readonly className: string;
};

export default function TableSearchInput({
    value,
    onChange,
    placeholder,
    ariaLabel,
    className,
}: Props) {
    return (
        <Input
            size="sm"
            icon={<Search />}
            placeholder={placeholder}
            aria-label={ariaLabel}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className={className}
        />
    );
}
