import { Check, Copy } from 'lucide-react';
import { Trans, useTranslation } from 'react-i18next';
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
    readonly serverUrl: string;
    readonly onClose: () => void;
};

export function CopyField({
    id,
    label,
    value,
}: {
    readonly id: string;
    readonly label: string;
    readonly value: string;
}) {
    const { t } = useTranslation();
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === value;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    id={id}
                    readOnly
                    value={value}
                    className="font-mono"
                    onFocus={(event) => event.currentTarget.select()}
                />
                <Button
                    type="button"
                    variant="outline-neutral"
                    onClick={() => copy(value)}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? t('Copied') : t('Copy')}
                </Button>
            </div>
        </div>
    );
}

function CopyBlock({
    id,
    label,
    value,
}: {
    readonly id: string;
    readonly label: string;
    readonly value: string;
}) {
    const { t } = useTranslation();
    const [copiedText, copy] = useClipboard();
    const copied = copiedText === value;

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <Label htmlFor={id}>{label}</Label>
                <Button
                    type="button"
                    size="sm"
                    variant="outline-neutral"
                    onClick={() => copy(value)}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? t('Copied') : t('Copy')}
                </Button>
            </div>
            <pre
                id={id}
                tabIndex={0}
                className="overflow-x-auto rounded-md border bg-muted p-3 font-mono text-xs"
            >
                {value}
            </pre>
        </div>
    );
}

export default function McpTokenDialog({ token, serverUrl, onClose }: Props) {
    const { t } = useTranslation();
    const claudeCodeCommand = `claude mcp add --transport http chronos ${serverUrl} --header "Authorization: Bearer ${token ?? ''}"`;
    const jsonConfig = JSON.stringify(
        {
            mcpServers: {
                chronos: {
                    url: serverUrl,
                    headers: { Authorization: `Bearer ${token ?? ''}` },
                },
            },
        },
        null,
        2,
    );

    return (
        <Dialog
            open={token !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('Connect an AI assistant')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            "Copy this token now. You won't be able to see it again. The assistant only sees the time you can see in Chronos. It can start and pause your timer in the desktop app and edit your own time, never anyone else's.",
                        )}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4">
                    <CopyField
                        id="mcp-server-url"
                        label={t('Server URL')}
                        value={serverUrl}
                    />
                    <CopyField
                        id="mcp-token"
                        label={t('Token')}
                        value={token ?? ''}
                    />
                    <CopyField
                        id="mcp-claude-code"
                        label={t('Claude Code command')}
                        value={claudeCodeCommand}
                    />
                    <CopyBlock
                        id="mcp-json-config"
                        label="Cursor (mcp.json)"
                        value={jsonConfig}
                    />
                    <p className="text-sm text-muted-foreground">
                        <Trans
                            i18nKey="Other clients that accept a remote (Streamable HTTP) server with headers, such as VS Code or Windsurf, use the URL above and the header <code>{{header}}</code>. Claude Desktop needs the <code>{{bridge}}</code> bridge. Connectors on claude.ai and ChatGPT are not supported yet."
                            values={{
                                header: 'Authorization: Bearer <token>',
                                bridge: 'mcp-remote',
                            }}
                            components={{
                                code: <code className="font-mono" />,
                            }}
                        />
                    </p>
                </div>

                <DialogFooter>
                    <Button type="button" onClick={onClose}>
                        {t('Done')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
