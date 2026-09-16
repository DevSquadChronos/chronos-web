import { Link, router, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { destroy as dismissGetStarted } from '@/routes/dashboard/getStarted';
import { index as membersIndex } from '@/routes/members';
import { index as projectsIndex } from '@/routes/projects';
import type { Organization } from '@/types';

type GetStarted = {
    projectCreated: boolean;
    taskAdded: boolean;
    teamInvited: boolean;
    dismissible: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    getStarted: GetStarted | null;
};

type Step = {
    label: string;
    done: boolean;
    action?: string;
    href?: string;
};

export default function GetStartedCard() {
    const { organizations, currentOrganizationId, getStarted } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (!currentOrganization || !getStarted) {
        return null;
    }

    const projectsUrl = projectsIndex({
        organization: currentOrganization.slug,
    }).url;
    const membersUrl = membersIndex({
        organization: currentOrganization.slug,
    }).url;

    const steps: Step[] = [
        { label: 'Name your organization', done: true },
        {
            label: 'Add your first project',
            done: getStarted.projectCreated,
            action: 'Projects & tasks',
            href: projectsUrl,
        },
        {
            label: 'Add a task to it',
            done: getStarted.taskAdded,
            action: 'Add task',
            href: projectsUrl,
        },
        {
            label: 'Invite your team',
            done: getStarted.teamInvited,
            action: 'People & roles',
            href: membersUrl,
        },
    ];

    const doneCount = steps.filter((step) => step.done).length;
    const nextStep = steps.find((step) => !step.done);

    return (
        <Card className="border-primary/30 bg-primary/4 dark:bg-primary/10">
            <CardHeader>
                <CardTitle>Get started</CardTitle>
                <CardDescription>
                    {doneCount} of {steps.length} done
                    {nextStep
                        ? ` — next up: ${nextStep.label.toLowerCase()}.`
                        : " — you're all set!"}
                </CardDescription>
            </CardHeader>

            <CardContent>
                <div className="space-y-4">
                    {steps.map((step) => (
                        <div
                            key={step.label}
                            className="flex items-center justify-between gap-6"
                        >
                            <div className="flex items-center gap-2">
                                {step.done ? (
                                    <div className="flex size-6 items-center justify-center rounded-full bg-primary">
                                        <Check className="size-4 text-primary-foreground" />
                                    </div>
                                ) : (
                                    <div className="flex size-6 items-center justify-center rounded-full border-2 border-card-foreground/50" />
                                )}
                                <p
                                    className={
                                        step.done
                                            ? 'text-muted-foreground line-through'
                                            : ''
                                    }
                                >
                                    {step.label}
                                </p>
                            </div>

                            {step.action && !step.done && step.href && (
                                <Button variant="outline" asChild>
                                    <Link href={step.href}>{step.action}</Link>
                                </Button>
                            )}
                        </div>
                    ))}
                </div>

                {getStarted.dismissible && (
                    <div className="flex justify-end pt-4">
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.delete(
                                    dismissGetStarted.url({
                                        organization: currentOrganization.slug,
                                    }),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Dismiss
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
