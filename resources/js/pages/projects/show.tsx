import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Users } from 'lucide-react';
import { useState } from 'react';
import AddProjectMembersDialog from '@/components/projects/add-project-members-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { index as projectsIndex } from '@/routes/projects';
import type { Organization } from '@/types';
import type { AvailableMember, Project, ProjectMember } from '@/types/projects';

type Props = {
    readonly project: Project;
    readonly members: ProjectMember[];
    readonly availableMembers: AvailableMember[];
    readonly availableSearch: string | null;
    readonly availableMembersTruncated: boolean;
    readonly canAddMembers: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function ProjectShow({
    project,
    members,
    availableMembers,
    availableSearch,
    availableMembersTruncated,
    canAddMembers,
}: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [addMembersOpen, setAddMembersOpen] = useState(false);

    return (
        <>
            <Head title={project.name} />

            {currentOrganization && (
                <Link
                    href={projectsIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to projects
                </Link>
            )}

            <Card>
                <CardContent className="grid gap-6">
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2">
                                <h1 className="text-2xl font-bold">
                                    {project.name}
                                </h1>
                                {project.isArchived ? (
                                    <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                        Archived
                                    </span>
                                ) : (
                                    <span className="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary">
                                        Active
                                    </span>
                                )}
                            </div>
                            <p className="mt-0.5 text-muted-foreground">
                                {project.description ?? 'No description.'}
                            </p>
                        </div>
                    </div>

                    <div>
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="flex items-center gap-2 font-semibold">
                                <Users className="size-4" />
                                Members
                            </h2>
                            {canAddMembers && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setAddMembersOpen(true)}
                                >
                                    <Plus />
                                    Add members
                                </Button>
                            )}
                        </div>

                        {members.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No members yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border rounded-lg border">
                                {members.map((member) => (
                                    <li
                                        key={member.id}
                                        className="flex items-center justify-between px-4 py-2.5"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">
                                                {member.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {member.email}
                                            </p>
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {member.joinedAt ?? '—'}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </CardContent>
            </Card>

            {currentOrganization && (
                <AddProjectMembersDialog
                    open={addMembersOpen}
                    onOpenChange={setAddMembersOpen}
                    organization={{ slug: currentOrganization.slug }}
                    project={{ id: project.id }}
                    availableMembers={availableMembers}
                    availableSearch={availableSearch}
                    availableMembersTruncated={availableMembersTruncated}
                />
            )}
        </>
    );
}
