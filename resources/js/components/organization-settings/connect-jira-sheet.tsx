import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { SyntheticEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { connect } from '@/routes/integrations/jira';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly onConnectingChange?: (connecting: boolean) => void;
};

const JIRA_SITE = /^[a-z0-9-]+\.atlassian\.net$/i;

function jiraSiteError(site: string): string | undefined {
    if (site.trim() === '') {
        return 'Enter your Jira site.';
    }

    return JIRA_SITE.test(site.trim())
        ? undefined
        : 'Use the full address, like yourcompany.atlassian.net.';
}

export default function ConnectJiraSheet({
    open,
    onOpenChange,
    organization,
    onConnectingChange,
}: Props) {
    const { t } = useTranslation();
    const [site, setSite] = useState('');
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);
    const siteInput = useRef<HTMLInputElement>(null);

    function setConnecting(connecting: boolean) {
        setProcessing(connecting);
        onConnectingChange?.(connecting);
    }

    function handleOpenChange(nextOpen: boolean) {
        if (processing) {
            return;
        }

        if (!nextOpen) {
            setSite('');
            setError(undefined);
        }

        onOpenChange(nextOpen);
    }

    function submit(event: SyntheticEvent<HTMLFormElement>) {
        event.preventDefault();

        const message = jiraSiteError(site);
        setError(message === undefined ? undefined : t(message));

        if (message !== undefined) {
            siteInput.current?.focus();

            return;
        }

        router.post(
            connect.url({ organization: organization.slug }),
            { site },
            {
                onStart: () => setConnecting(true),
                onError: (errors) => {
                    setConnecting(false);
                    setError(errors.site);
                    siteInput.current?.focus();
                },
                onHttpException: () => setConnecting(false),
                onNetworkError: () => setConnecting(false),
            },
        );
    }

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('Connect Jira')}</SheetTitle>
                    <SheetDescription>
                        {t(
                            'Sign in with Atlassian to give Chronos read access to the projects on your Jira site.',
                        )}
                    </SheetDescription>
                </SheetHeader>

                <form
                    noValidate
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetBody>
                        <div className="grid gap-2">
                            <Label htmlFor="connect-jira-site">
                                {t('Jira site')} <span aria-hidden>*</span>
                            </Label>
                            <Input
                                ref={siteInput}
                                id="connect-jira-site"
                                type="text"
                                required
                                autoFocus
                                placeholder={t(
                                    'e.g. yourcompany.atlassian.net',
                                )}
                                value={site}
                                onChange={(event) =>
                                    setSite(event.target.value)
                                }
                                aria-invalid={Boolean(error)}
                                aria-describedby="connect-jira-site-hint"
                            />
                            {error ? (
                                <InputError
                                    id="connect-jira-site-hint"
                                    message={error}
                                />
                            ) : (
                                <p
                                    id="connect-jira-site-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    {t(
                                        'The address your team uses to open Jira.',
                                    )}
                                </p>
                            )}
                        </div>
                    </SheetBody>

                    <SheetFooter>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            disabled={processing}
                            onClick={() => handleOpenChange(false)}
                        >
                            {t('Cancel')}{' '}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {processing
                                ? t('Connecting…')
                                : t('Continue to Atlassian')}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
