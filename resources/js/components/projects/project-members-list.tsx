import { X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import UserAvatar from '@/components/user-avatar';
import type { ProjectMember } from '@/types/projects';

type Props = {
    readonly members: ProjectMember[];
    readonly canRemove: boolean;
    readonly onRemove: (member: ProjectMember) => void;
};

export default function ProjectMembersList({
    members,
    canRemove,
    onRemove,
}: Props) {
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
                    <div className="flex min-w-0 flex-1 items-start gap-3">
                        <UserAvatar user={member} />
                        <div className="flex w-full items-center justify-between gap-4">
                            <div>
                                <p className="truncate text-sm font-medium">
                                    {member.name}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {member.email}
                                </p>
                                <p className="text-xs whitespace-nowrap text-muted-foreground">
                                    {member.joinedAt ?? '—'}
                                </p>
                            </div>

                            {canRemove && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => onRemove(member)}
                                >
                                    <X />
                                    <span className="sr-only">
                                        {`Remove ${member.name}`}
                                    </span>
                                </Button>
                            )}
                        </div>
                    </div>
                </li>
            ))}
        </ul>
    );
}
