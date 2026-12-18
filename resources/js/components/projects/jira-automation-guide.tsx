import { Copy, ExternalLink, Zap } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';
import type { ProjectJiraAutomation } from '@/types/tasks';

// Jira shows this text on the work item, so it is the same in every language.
const LINK_TEXT = 'Start Chronos timer';

function CopyValue({
    label,
    value,
}: {
    readonly label: string;
    readonly value: string;
}) {
    const { t } = useTranslation();
    const [, copy] = useClipboard();

    async function copyValue() {
        if (await copy(value)) {
            toast.success(t('Copied'));
        } else {
            toast.error(t('Could not copy. Select the text and copy it.'));
        }
    }

    return (
        <div className="flex items-start gap-3">
            <code className="min-w-0 flex-1 rounded-md border bg-muted px-3 py-2 font-mono text-xs break-all whitespace-pre-wrap">
                {value}
            </code>
            <Button
                type="button"
                size="sm"
                variant="outline-neutral"
                onClick={copyValue}
                aria-label={t('Copy {{what}}', { what: label })}
            >
                <Copy />
                {t('Copy')}
            </Button>
        </div>
    );
}

function Step({
    number,
    children,
}: {
    readonly number: number;
    readonly children: ReactNode;
}) {
    return (
        <li className="flex flex-col gap-2">
            <div className="flex gap-2 text-sm">
                <span className="font-semibold">{number}.</span>
                <div className="flex min-w-0 flex-1 flex-col gap-2">
                    {children}
                </div>
            </div>
        </li>
    );
}

export default function JiraAutomationGuide({
    automation,
}: {
    readonly automation: ProjectJiraAutomation;
}) {
    const { t } = useTranslation();

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    <Zap />
                    {t('Jira automation guide')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('Jira automation guide')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'Add a "{{linkText}}" link to every work item of this project with a Jira automation rule, so members start the timer in one click. Do this once for each Jira project.',
                            { linkText: LINK_TEXT },
                        )}
                    </DialogDescription>
                </DialogHeader>

                <ol className="flex flex-col gap-5">
                    <Step number={1}>
                        <p>
                            {t(
                                'Open the automation settings of the Jira project. You need to be a project admin in Jira.',
                            )}
                        </p>
                        <ul className="flex flex-col gap-1">
                            {automation.jiraProjects.map((jiraProject) => (
                                <li key={jiraProject.key}>
                                    <a
                                        href={jiraProject.automationUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                                    >
                                        {t('Automation settings of {{key}}', {
                                            key: jiraProject.key,
                                        })}
                                        <ExternalLink className="size-3.5" />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </Step>

                    <Step number={2}>
                        <p>
                            {t(
                                'Create a rule with the trigger "{{trigger}}".',
                                { trigger: 'Work item created' },
                            )}
                        </p>
                    </Step>

                    <Step number={3}>
                        <p>
                            {t(
                                'Add the action "{{action}}" with this link address:',
                                { action: 'Add web link to work item' },
                            )}
                        </p>
                        <CopyValue
                            label={t('Link address')}
                            value={automation.startUrl}
                        />
                    </Step>

                    <Step number={4}>
                        <p>{t('Use this link text:')}</p>
                        <CopyValue label={t('Link text')} value={LINK_TEXT} />
                    </Step>

                    <Step number={5}>
                        <p>
                            {t(
                                'Save the rule and turn it on. New work items get the link from now on.',
                            )}
                        </p>
                    </Step>
                </ol>

                <div className="flex flex-col gap-2 border-t pt-4 text-sm">
                    <p className="font-medium">
                        {t('Existing work items (optional)')}
                    </p>
                    <p className="text-muted-foreground">
                        {t(
                            'To add the link to work items created before the rule, create a second rule with a manual trigger, the same action and this JQL, and run it once:',
                        )}
                    </p>
                    <CopyValue label="JQL" value={automation.backfillJql} />
                    <p className="text-muted-foreground">
                        {t(
                            'Run it only once: running it again adds the link a second time.',
                        )}
                    </p>
                </div>
            </DialogContent>
        </Dialog>
    );
}
