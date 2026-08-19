import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';
import type { Project } from '@/types/projects';

type Member = {
    id: number;
    name: string;
    email: string;
    joinedAt: string | null;
};

type AvailableMember = {
    id: number;
    name: string;
    email: string;
};

type Props = {
    readonly project: Project;
    readonly members: Member[];
    readonly availableMembers: AvailableMember[];
    readonly availableSearch: string | null;
    readonly canAddMembers: boolean;
};

export default function ProjectShow({ project, members }: Props) {
    return (
        <>
            <Head title={project.name} />

            <Heading
                title={project.name}
                description={project.description ?? undefined}
            />

            <Card>
                <CardContent>
                    <ul>
                        {members.map((member) => (
                            <li key={member.id}>
                                {member.name} ({member.email})
                            </li>
                        ))}
                    </ul>
                </CardContent>
            </Card>
        </>
    );
}
