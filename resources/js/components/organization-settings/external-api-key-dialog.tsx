import { Check, Copy } from 'lucide-react';
import { useTranslation } from 'react-i18next';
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

export default function ExternalApiKeyDialog({ apiKey, onClose }: Props) {
    const { t } = useTranslation();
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
                    <DialogTitle>
                        {t('orgSettings.integrations.apiKey')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('orgSettings.integrations.apiKeyDescription')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="external-api-key">
                        {t('orgSettings.integrations.apiKey')}
                    </Label>
                    <div className="flex gap-2">
                        <Input
                            id="external-api-key"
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
                            {copied ? t('common.copied') : t('common.copy')}
                        </Button>
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" onClick={onClose}>
                        {t('orgSettings.integrations.done')}{' '}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
