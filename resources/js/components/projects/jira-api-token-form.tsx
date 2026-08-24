import { Form } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store as connectJira } from '@/routes/projects/jira';
import type { JiraConnection } from '@/types/jira';

type Props = {
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly jira: JiraConnection;
};

export default function JiraApiTokenForm({
    organization,
    project,
    jira,
}: Props) {
    const isConnected = jira.status === 'connected';

    return (
        <Form
            {...connectJira.form({
                organization: organization.slug,
                project: project.id,
            })}
            disableWhileProcessing
            options={{ preserveScroll: true }}
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="jira-site">Jira site</Label>
                        <Input
                            id="jira-site"
                            name="site"
                            required
                            placeholder="acme.atlassian.net"
                            defaultValue={jira.siteHost ?? ''}
                            aria-invalid={Boolean(errors.site)}
                        />
                        <InputError message={errors.site} />
                        <p className="text-xs text-muted-foreground">
                            The address you see in Jira, without https://.
                        </p>
                    </div>

                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="jira-project-key">
                                Project key
                            </Label>
                            <Input
                                id="jira-project-key"
                                name="project_key"
                                required
                                placeholder="CHR"
                                defaultValue={jira.linkedProject?.key ?? ''}
                                aria-invalid={Boolean(errors.project_key)}
                            />
                            <InputError message={errors.project_key} />
                            <p className="text-xs text-muted-foreground">
                                The prefix of your issue keys — CHR in CHR-42.
                            </p>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="jira-email">Atlassian email</Label>
                            <Input
                                id="jira-email"
                                name="email"
                                type="email"
                                required
                                placeholder="you@acme.com"
                                defaultValue={jira.email ?? ''}
                                aria-invalid={Boolean(errors.email)}
                            />
                            <InputError message={errors.email} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="jira-api-token">API token</Label>
                        <Input
                            id="jira-api-token"
                            name="api_token"
                            type="password"
                            required
                            autoComplete="off"
                            placeholder="••••••••••••••••"
                            aria-invalid={Boolean(errors.api_token)}
                        />
                        <InputError message={errors.api_token} />
                        <p className="text-xs text-muted-foreground">
                            <a
                                href="https://id.atlassian.com/manage-profile/security/api-tokens"
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 underline underline-offset-4 hover:text-foreground"
                            >
                                Create an API token
                                <ExternalLink className="size-3" />
                            </a>{' '}
                            on your Atlassian account. Atlassian shows it only
                            once. We store it encrypted and never show it again,
                            so re-enter it whenever you change these settings.
                        </p>
                    </div>

                    <Button type="submit" className="w-fit">
                        {processing && <Spinner />}
                        {isConnected ? 'Update connection' : 'Connect Jira'}
                    </Button>
                </>
            )}
        </Form>
    );
}
