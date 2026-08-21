import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import JiraConnectionCard from '@/components/projects/jira-connection-card';
import JiraSprintSyncCard from '@/components/projects/jira-sprint-sync-card';
import { show as showProject } from '@/routes/projects';
import type { Organization } from '@/types';
import type { JiraBoardOption, JiraConnection } from '@/types/jira';
import type { Project } from '@/types/projects';

type Props = {
    readonly project: Project;
    readonly jira: JiraConnection;
    readonly jiraBoards: JiraBoardOption[];
    readonly canManageIntegrations: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function ProjectSettings({
    project,
    jira,
    jiraBoards,
    canManageIntegrations,
}: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    return (
        <>
            <Head title={`${project.name} settings`} />

            {currentOrganization && (
                <Link
                    href={showProject.url({
                        organization: currentOrganization.slug,
                        project: project.id,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to {project.name}
                </Link>
            )}

            <Heading
                title="Project settings"
                description="Connect this project to the tools your team already uses."
            />

            <div className="max-w-2xl">
                {currentOrganization && (
                    <>
                        <JiraConnectionCard
                            organization={{ slug: currentOrganization.slug }}
                            project={{ id: project.id }}
                            jira={jira}
                            canManage={canManageIntegrations}
                        />

                        <div className="mt-6">
                            <JiraSprintSyncCard
                                organization={{
                                    slug: currentOrganization.slug,
                                }}
                                project={{ id: project.id }}
                                jira={jira}
                                boards={jiraBoards}
                                canManage={canManageIntegrations}
                            />
                        </div>
                    </>
                )}
            </div>
        </>
    );
}
