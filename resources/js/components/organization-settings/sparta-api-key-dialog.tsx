import { Check, Copy } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = {
    readonly apiKey: string | null;
    readonly onClose: () => void;
};

export default function SpartaApiKeyDialog({ apiKey, onClose }: Props) {
    const [copiedText, copy] = useClipboard();
    const copied = apiKey !== null && copiedText === apiKey;

    return (
        <Dialog
            open={apiKey !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Sparta API key</DialogTitle>
                    <DialogDescription>
                        Copy this key now. You won't be able to see it again.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="sparta-api-key">API key</Label>
                    <div className="flex gap-2">
                        <Input
                            id="sparta-api-key"
                            readOnly
                            value={apiKey ?? ''}
                            className="font-mono"
                            onFocus={(event) => event.currentTarget.select()}
                        />
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => apiKey !== null && copy(apiKey)}
                        >
                            {copied ? <Check /> : <Copy />}
                            {copied ? 'Copied' : 'Copy'}
                        </Button>
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" onClick={onClose}>
                        Done
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
