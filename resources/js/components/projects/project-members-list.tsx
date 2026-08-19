import UserAvatar from '@/components/user-avatar';
import type { ProjectMember } from '@/types/projects';

type Props = {
    readonly members: ProjectMember[];
};

export default function ProjectMembersList({ members }: Props) {
    if (members.length === 0) {
        return <p className="text-sm text-muted-foreground">No members yet.</p>;
    }

    return (
        <ul className="divide-y divide-border rounded-lg border border-border">
            {members.map((member) => (
                <li
                    key={member.id}
                    className="flex items-center gap-2 px-2 py-2.5"
                >
                    <div className="flex min-w-0 flex-1 items-center gap-3">
                        <UserAvatar user={member} />
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                {member.name}
                            </p>
                            <p className="truncate text-sm text-muted-foreground">
                                {member.email}
                            </p>
                        </div>
                    </div>
                    <p className="shrink-0 pl-2 text-sm whitespace-nowrap text-muted-foreground">
                        {member.joinedAt ?? '—'}
                    </p>
                </li>
            ))}
        </ul>
    );
}
