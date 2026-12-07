import { KeyRound } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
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
    readonly token: string | null;
    readonly onClose: () => void;
};

export default function McpTokenDialog({ token, onClose }: Props) {
    const { t } = useTranslation();
    const [, copy] = useClipboard();

    async function copyToken() {
        if (token !== null && (await copy(token))) {
            toast.success(t('Token copied'));
            onClose();
        }
    }

    return (
        <Dialog
            open={token !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Copy your token now')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'You won’t see it again. Paste it in place of <token> in the steps.',
                        )}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="mcp-token">{t('Token')}</Label>
                    <Input
                        id="mcp-token"
                        readOnly
                        value={token ?? ''}
                        className="font-mono"
                        onFocus={(event) => event.currentTarget.select()}
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline-neutral"
                        onClick={onClose}
                    >
                        {t('Done')}
                    </Button>
                    <Button type="button" onClick={copyToken}>
                        <KeyRound />
                        {t('Copy token')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
