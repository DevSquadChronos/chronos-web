import { useTranslation } from 'react-i18next';
import { AvatarGroup, AvatarGroupCount } from '@/components/ui/avatar';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const COIN_COLORS = [
    'bg-green-500 dark:bg-green-500',
    'bg-violet-500 dark:bg-violet-500',
    'bg-pink-500 dark:bg-pink-500',
    'bg-rose-500 dark:bg-rose-500',
    'bg-sky-500 dark:bg-sky-500',
    'bg-amber-500 dark:bg-amber-500',
];

function coinColor(userId: number): string {
    return COIN_COLORS[userId % COIN_COLORS.length];
}

type CoinUser = {
    id: number;
    name: string;
    avatar?: string | null;
};

type Props = {
    readonly members: CoinUser[];
    readonly total: number;
    readonly max?: number;
};

export function UserCoins({ members, total, max = 5 }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();

    if (total === 0) {
        return (
            <span className="text-sm text-muted-foreground">
                {t('ui.userCoins.empty')}
            </span>
        );
    }

    const visible = members.slice(0, max);
    const overflow = total - visible.length;

    return (
        <AvatarGroup>
            {visible.map((member) => (
                <UserAvatar
                    key={member.id}
                    user={member}
                    fallbackClassName={cn(
                        coinColor(member.id),
                        'tracking-[0.3px] text-white dark:text-white',
                    )}
                />
            ))}

            {overflow > 0 && (
                <AvatarGroupCount>+{number(overflow)}</AvatarGroupCount>
            )}
        </AvatarGroup>
    );
}
