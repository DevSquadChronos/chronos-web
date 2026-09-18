import { Link, router, usePage } from '@inertiajs/react';
import { Circle, CircleCheck } from 'lucide-react';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';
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

    const organizationSlug = currentOrganization.slug;
    const projectsUrl = projectsIndex({ organization: organizationSlug }).url;
    const membersUrl = membersIndex({ organization: organizationSlug }).url;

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
        <Card className="gap-4 rounded-xl bg-card py-5">
            <CardHeader className="px-5">
                <CardTitle className="text-xs font-semibold tracking-[0.3px] text-slate-400">
                    Get started
                </CardTitle>
                <CardDescription className="text-sm font-medium text-foreground">
                    {doneCount} of {steps.length} done
                    {nextStep
                        ? ` — next up: ${nextStep.label.toLowerCase()}.`
                        : " — you're all set!"}
                </CardDescription>
                {getStarted.dismissible && (
                    <CardAction>
                        <button
                            type="button"
                            aria-label="Dismiss get started checklist"
                            onClick={() =>
                                router.delete(
                                    dismissGetStarted.url({
                                        organization: currentOrganization.slug,
                                    }),
                                    { preserveScroll: true },
                                )
                            }
                            className="rounded-xs text-lg leading-7 text-slate-400 transition-colors hover:text-slate-500 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring dark:hover:text-slate-300"
                        >
                            ×
                        </button>
                    </CardAction>
                )}
            </CardHeader>

            <CardContent className="px-5">
                <div className="space-y-4">
                    {steps.map((step) => (
                        <div
                            key={step.label}
                            className="flex items-center justify-between gap-6"
                        >
                            <div className="flex items-center gap-3">
                                {step.done ? (
                                    <CircleCheck
                                        className="size-6 shrink-0 text-indigo-500 dark:text-indigo-400"
                                        strokeWidth={1.5}
                                    />
                                ) : (
                                    <Circle
                                        className="size-6 shrink-0 text-slate-300 dark:text-slate-600"
                                        strokeWidth={1.5}
                                    />
                                )}
                                <p
                                    className={cn(
                                        'text-sm',
                                        step.done
                                            ? 'text-slate-400'
                                            : 'text-foreground',
                                    )}
                                >
                                    {step.label}
                                </p>
                            </div>

                            {step.action && !step.done && step.href && (
                                <Link
                                    href={step.href}
                                    className="shrink-0 rounded-md bg-indigo-50 px-2.5 py-1 text-xs font-medium tracking-[0.3px] text-indigo-700 transition-colors hover:bg-indigo-100 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring dark:bg-indigo-950 dark:text-indigo-300 dark:hover:bg-indigo-900"
                                >
                                    {step.action}
                                </Link>
                            )}
                        </div>
                    ))}
                </div>
            </CardContent>
        </Card>
    );
}
