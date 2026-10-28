import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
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
import { show as jiraIntegration } from '@/routes/integrations/jira';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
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
}: Props) {
    const [site, setSite] = useState('');
    const [error, setError] = useState<string>();

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            setSite('');
            setError(undefined);
        }

        onOpenChange(nextOpen);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const message = jiraSiteError(site);
        setError(message);

        if (message === undefined) {
            handleOpenChange(false);
            router.visit(jiraIntegration({ organization: organization.slug }));
        }
    }

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>Connect Jira</SheetTitle>
                    <SheetDescription>
                        Sign in with Atlassian to give Chronos read access to
                        the projects on your Jira site.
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
                                Jira site
                                <span aria-hidden>*</span>
                            </Label>
                            <Input
                                id="connect-jira-site"
                                type="text"
                                required
                                autoFocus
                                placeholder="e.g. yourcompany.atlassian.net"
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
                                    The address your team uses to open Jira.
                                </p>
                            )}
                        </div>
                    </SheetBody>

                    <SheetFooter>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => handleOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit">Continue to Atlassian</Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
