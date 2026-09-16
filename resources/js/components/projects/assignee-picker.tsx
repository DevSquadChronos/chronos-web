import { useMemo } from 'react';
import InputError from '@/components/input-error';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import UserAvatar from '@/components/user-avatar';
import type { ProjectMember } from '@/types/projects';

type StaleAssignee = {
    id: number;
    name: string;
    avatar: string | null;
};

type Props = {
    readonly members: ProjectMember[];
    readonly value: number | null;
    readonly onChange: (value: number | null) => void;
    readonly error?: string;
    /** The task's current assignee, shown pinned and labeled even if they've since left the project. */
    readonly staleAssignee?: StaleAssignee | null;
};

export default function AssigneePicker({
    members,
    value,
    onChange,
    error,
    staleAssignee = null,
}: Props) {
    const options: ComboboxOption[] = useMemo(() => {
        const memberOptions = members.map((member) => ({
            value: String(member.id),
            label: member.name,
            icon: <UserAvatar user={member} size="sm" />,
        }));

        if (
            staleAssignee &&
            !members.some((member) => member.id === staleAssignee.id)
        ) {
            memberOptions.push({
                value: String(staleAssignee.id),
                label: `${staleAssignee.name} (no longer a member)`,
                icon: <UserAvatar user={staleAssignee} size="sm" />,
            });
        }

        return memberOptions;
    }, [members, staleAssignee]);

    return (
        <div className="grid gap-2">
            <Label>
                Assignee
                <span className="font-normal text-muted-foreground">
                    Optional
                </span>
            </Label>

            <Combobox
                label="Assignee"
                allLabel="Unassigned"
                value={value !== null ? String(value) : null}
                groups={[{ heading: 'Project members', options }]}
                onChange={(next) =>
                    onChange(next === null ? null : Number(next))
                }
                className="w-full"
            />

            <InputError message={error} />
        </div>
    );
}
