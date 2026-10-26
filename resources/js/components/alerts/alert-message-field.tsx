import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { MESSAGE_MAX } from '@/lib/alerts';

type Props = {
    readonly value: string;
    readonly error?: string;
    readonly onChange: (message: string) => void;
};

export default function AlertMessageField({ value, error, onChange }: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="alert-message">Message</Label>
            <Textarea
                id="alert-message"
                value={value}
                maxLength={MESSAGE_MAX}
                onChange={(event) => onChange(event.target.value)}
                className="h-24 resize-none"
                aria-invalid={Boolean(error)}
            />
            <InputError message={error} />
        </div>
    );
}
