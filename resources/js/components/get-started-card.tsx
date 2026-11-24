import { Link, usePage } from '@inertiajs/react';
import { Circle, CircleCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as membersIndex } from '@/routes/members';
import { index as projectsIndex } from '@/routes/projects';
import type { Organization } from '@/types';

type GetStarted = {
    projectCreated: boolean;
    taskAdded: boolean;
    teamInvited: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    getStarted: GetStarted | null;
};

type Step = {
    labelKey: string;
    done: boolean;
    actionKey?: string;
    href?: string;
};

export default function GetStartedCard() {
    const { t } = useTranslation();
    const { locale } = useFormat();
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
        { labelKey: 'dashboard.getStarted.organization', done: true },
        {
            labelKey: 'dashboard.getStarted.firstProject',
            done: getStarted.projectCreated,
            actionKey: 'dashboard.getStarted.actionProjects',
            href: projectsUrl,
        },
        {
            labelKey: 'dashboard.getStarted.firstTask',
            done: getStarted.taskAdded,
            actionKey: 'dashboard.getStarted.actionTask',
            href: projectsUrl,
        },
        {
            labelKey: 'dashboard.getStarted.invite',
            done: getStarted.teamInvited,
            actionKey: 'dashboard.getStarted.actionPeople',
            href: membersUrl,
        },
    ];

    const doneCount = steps.filter((step) => step.done).length;
    const nextStep = steps.find((step) => !step.done);

    if (!nextStep) {
        return null;
    }

    return (
        <Card className="gap-4 rounded-xl bg-card py-5">
            <CardHeader className="px-5">
                <CardTitle className="text-xs font-semibold tracking-[0.3px] text-slate-400">
                    {t('dashboard.getStarted.title')}
                </CardTitle>
                <CardDescription className="text-sm font-medium text-foreground">
                    {t('dashboard.getStarted.progress', {
                        done: doneCount,
                        total: steps.length,
                        next: t(nextStep.labelKey).toLocaleLowerCase(locale),
                    })}
                </CardDescription>
            </CardHeader>

            <CardContent className="px-5">
                <div className="space-y-4">
                    {steps.map((step) => (
                        <div
                            key={step.labelKey}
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
                                    {t(step.labelKey)}
                                </p>
                            </div>

                            {step.actionKey &&
                                !step.done &&
                                step.href && (
                                    <Link
                                        href={step.href}
                                        className="shrink-0 rounded-md bg-indigo-50 px-2.5 py-1 text-xs font-medium tracking-[0.3px] text-indigo-700 transition-colors hover:bg-indigo-100 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring dark:bg-indigo-950 dark:text-indigo-300 dark:hover:bg-indigo-900"
                                    >
                                        {t(step.actionKey)}
                                    </Link>
                                )}
                        </div>
                    ))}
                </div>
            </CardContent>
        </Card>
    );
}
