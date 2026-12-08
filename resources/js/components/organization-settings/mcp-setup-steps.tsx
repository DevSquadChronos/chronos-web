import { ChevronDown, ChevronUp, Copy } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useClipboard } from '@/hooks/use-clipboard';
import { mcpAssistants } from '@/lib/mcp';
import type { McpStep, McpStepValue } from '@/lib/mcp';

export function McpCopyValue({ value }: { readonly value: McpStepValue }) {
    const { t } = useTranslation();
    const [, copy] = useClipboard();
    const whatLabel = t(value.what);

    async function copyValue() {
        if (await copy(value.value)) {
            toast.success(t('{{what}} copied', { what: whatLabel }));
        }
    }

    return (
        <div className="flex items-start gap-3">
            <code className="min-w-0 flex-1 rounded-md border bg-muted px-3 py-2 font-mono text-xs break-all whitespace-pre-wrap">
                {value.value}
            </code>
            <Button
                type="button"
                size="sm"
                variant="outline-neutral"
                onClick={copyValue}
                aria-label={t('Copy {{what}}', {
                    what: whatLabel.toLowerCase(),
                })}
            >
                <Copy />
                {t('Copy')}
            </Button>
        </div>
    );
}

function StepList({ steps }: { readonly steps: readonly McpStep[] }) {
    return (
        <ol className="flex flex-col gap-5">
            {steps.map((step, position) => (
                <li key={step.label} className="flex flex-col gap-2">
                    <p className="text-sm font-semibold">
                        {position + 1}. {step.label}
                    </p>
                    {step.text !== undefined && (
                        <p className="text-sm text-pretty text-muted-foreground">
                            {step.text}
                        </p>
                    )}
                    {step.value !== undefined && (
                        <McpCopyValue value={step.value} />
                    )}
                </li>
            ))}
        </ol>
    );
}

export default function McpSetupSteps({
    url,
    organizationSlug,
    hasToken,
}: {
    readonly url: string;
    readonly organizationSlug: string;
    readonly hasToken: boolean;
}) {
    const { t } = useTranslation();
    const assistants = mcpAssistants(t, url, organizationSlug, hasToken);
    const [selected, setSelected] = useState(assistants[0].key);
    const [showTokenSteps, setShowTokenSteps] = useState(false);
    const assistant =
        assistants.find((candidate) => candidate.key === selected) ??
        assistants[0];

    return (
        <div className="flex flex-col gap-5">
            <Tabs
                value={assistant.key}
                onValueChange={(key) => {
                    setSelected(key);
                    setShowTokenSteps(false);
                }}
            >
                <TabsList aria-label={t('Your assistant')}>
                    {assistants.map((candidate) => (
                        <TabsTrigger key={candidate.key} value={candidate.key}>
                            {candidate.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>

            <StepList steps={assistant.signIn} />

            {assistant.token !== null && (
                <>
                    <Separator />
                    <div>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            aria-expanded={showTokenSteps}
                            onClick={() => setShowTokenSteps(!showTokenSteps)}
                        >
                            {showTokenSteps
                                ? t('Hide the token steps')
                                : t('Can’t sign in? Use a token')}
                            {showTokenSteps ? <ChevronUp /> : <ChevronDown />}
                        </Button>
                    </div>
                    {showTokenSteps && <StepList steps={assistant.token} />}
                </>
            )}
        </div>
    );
}
