import { Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();

    if (members.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('projects.members.empty')}
            </p>
        );
    }

    return (
        <ul className="divide-y divide-slate-100 dark:divide-slate-800">
            {members.map((member) => (
                <li
                    key={member.id}
                    className="flex items-center gap-2 px-2 py-2.5"
                >
                    <div className="flex min-w-0 flex-1 items-start gap-3">
                        <UserAvatar user={member} />
                        <div className="flex w-full min-w-0 items-center justify-between gap-4">
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium">
                                    {member.name}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {member.role}
                                </p>
                            </div>

                            {canRemove && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="shrink-0"
                                    onClick={() => onRemove(member)}
                                >
                                    <Trash2 className="text-slate-400" />
                                    <span className="sr-only">
                                        {t('projects.members.removeLabel', {
                                            name: member.name,
                                        })}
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
