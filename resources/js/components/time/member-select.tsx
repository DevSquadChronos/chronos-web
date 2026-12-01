import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { Combobox } from '@/components/ui/combobox';
import UserAvatar from '@/components/user-avatar';
import type {
    EditTimeMember,
    EditTimeMemberGroups,
} from '@/types/time-entries';

type Props = Readonly<{
    members: EditTimeMemberGroups;
    selectedMemberId: number;
    viewingSelf: boolean;
    onSelect: (memberId: number | null) => void;
    className?: string;
    triggerIcon?: ReactNode;
}>;

function toComboboxOption(member: EditTimeMember): ComboboxOption {
    return {
        value: String(member.id),
        label: member.name,
        icon: (
            <UserAvatar
                user={{ name: member.name, avatar: member.avatar }}
                size="sm"
            />
        ),
    };
}

export default function MemberSelect({
    members,
    selectedMemberId,
    viewingSelf,
    onSelect,
    className,
    triggerIcon,
}: Props) {
    const { t } = useTranslation();
    const groups: ComboboxGroup[] = useMemo(
        () =>
            [
                {
                    heading: t('Active'),
                    options: members.active.map(toComboboxOption),
                },
                {
                    heading: t('Deactivated'),
                    options: members.deactivated.map(toComboboxOption),
                },
            ].filter((group) => group.options.length > 0),
        [members, t],
    );

    return (
        <Combobox
            label={t('Member')}
            allLabel={t('My own time')}
            size="sm"
            className={className}
            triggerIcon={triggerIcon}
            value={viewingSelf ? null : String(selectedMemberId)}
            groups={groups}
            onChange={(value) =>
                onSelect(value === null ? null : Number(value))
            }
        />
    );
}
