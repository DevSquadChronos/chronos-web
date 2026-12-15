import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

type JiraStartFailure = 'not_found' | 'not_member' | 'jira_unavailable';

type JiraStartProps = {
    readonly issueKey: string;
    readonly taskTitle: string | null;
    readonly projectName: string | null;
    readonly callbackUrl: string | null;
    readonly failure: JiraStartFailure | null;
};

export default function JiraStart({
    issueKey,
    taskTitle,
    projectName,
    callbackUrl,
    failure,
}: JiraStartProps) {
    const { t } = useTranslation();

    useEffect(() => {
        if (callbackUrl !== null) {
            globalThis.location.href = callbackUrl;
        }
    }, [callbackUrl]);

    const failureMessage = (reason: JiraStartFailure | null): string => {
        switch (reason) {
            case 'not_member':
                return t(
                    '{{issueKey}} is in a Chronos project you are not a member of, so you cannot track time on it. Ask a project manager to add you, then try again.',
                    { issueKey },
                );
            case 'jira_unavailable':
                return t(
                    'We could not reach Jira to load {{issueKey}}. Try again in a moment, or ask an administrator to check the Jira integration.',
                    { issueKey },
                );
            default:
                return t(
                    'No task can be tracked for {{issueKey}}. Check that the work item is open, is not an epic, and that its Jira project is linked to a Chronos project.',
                    { issueKey },
                );
        }
    };

    return (
        <>
            <Head title={t('Start timer')} />

            <div className="flex flex-col gap-5">
                {callbackUrl === null ? (
                    <p className="text-sm text-body">
                        {failureMessage(failure)}
                    </p>
                ) : (
                    <>
                        <p className="text-sm text-body">
                            {t(
                                'Opening the Chronos app to track {{issueKey}} {{taskTitle}} in {{projectName}}.',
                                { issueKey, taskTitle, projectName },
                            )}
                        </p>

                        <Button asChild size="lg" display="block">
                            <a href={callbackUrl}>{t('Open Chronos app')}</a>
                        </Button>
                    </>
                )}

                <TextLink href={home()} className="text-center text-sm">
                    {t('Back to Chronos')}
                </TextLink>
            </div>
        </>
    );
}

JiraStart.layout = {
    titleKey: 'Start timer',
    descriptionKey: 'Start tracking this Jira work item in the Chronos app.',
};
