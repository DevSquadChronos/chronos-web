import UserAvatar from '@/components/user-avatar';
import { cn } from '@/lib/utils';

type Props = {
    readonly user: { name: string; avatar?: string | null };
    readonly className?: string;
};

export function AvatarLabelGroup({ user, className }: Props) {
    return (
        <div className={cn('flex items-center gap-2', className)}>
            <UserAvatar user={user} />
            <span className="truncate text-xs font-medium tracking-[0.3px] text-foreground">
                {user.name}
            </span>
        </div>
    );
}
