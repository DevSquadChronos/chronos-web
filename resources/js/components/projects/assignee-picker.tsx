import { Check } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import UserAvatar from '@/components/user-avatar';
import { cn } from '@/lib/utils';
import type { ProjectMember } from '@/types/projects';

const OPTION_CLASSES =
    'flex w-full items-center justify-between gap-3 rounded-lg px-2 py-2 text-left hover:bg-muted/60';

type StaleAssignee = {
    id: number;
    name: string;
    avatar: string | null;
};

type Props = {
    readonly id: string;
    readonly members: ProjectMember[];
    readonly value: number | null;
    readonly onChange: (value: number | null) => void;
    readonly error?: string;
    /** The task's current assignee, shown pinned and labeled even if they've since left the project. */
    readonly staleAssignee?: StaleAssignee | null;
};

export default function AssigneePicker({
    id,
    members,
    value,
    onChange,
    error,
    staleAssignee = null,
}: Props) {
    const [search, setSearch] = useState('');

    const query = search.trim().toLowerCase();
    const matchingMembers =
        query === ''
            ? members
            : members.filter(
                  (member) =>
                      member.name.toLowerCase().includes(query) ||
                      member.email.toLowerCase().includes(query),
              );

    const selectedMember =
        members.find((member) => member.id === value) ??
        (staleAssignee && staleAssignee.id === value
            ? {
                  id: staleAssignee.id,
                  name: staleAssignee.name,
                  email: 'No longer a project member',
                  avatar: staleAssignee.avatar,
                  joinedAt: null,
              }
            : null);

    const visibleMembers =
        selectedMember && !matchingMembers.includes(selectedMember)
            ? [selectedMember, ...matchingMembers]
            : matchingMembers;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                Assignee
                <span className="font-normal text-muted-foreground">
                    Optional
                </span>
            </Label>

            <Input
                id={id}
                type="search"
                placeholder="Search by name or email"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                aria-invalid={Boolean(error)}
            />

            <div
                role="radiogroup"
                aria-label="Assignee"
                className="max-h-48 space-y-1 overflow-y-auto"
            >
                <button
                    type="button"
                    role="radio"
                    aria-checked={value === null}
                    onClick={() => onChange(null)}
                    className={cn(OPTION_CLASSES, value === null && 'bg-muted')}
                >
                    <span className="text-sm font-medium">Unassigned</span>

                    {value === null && (
                        <Check className="size-4 shrink-0 text-muted-foreground" />
                    )}
                </button>

                {visibleMembers.map((member) => (
                    <button
                        key={member.id}
                        type="button"
                        role="radio"
                        aria-checked={value === member.id}
                        onClick={() => onChange(member.id)}
                        className={cn(
                            OPTION_CLASSES,
                            value === member.id && 'bg-muted',
                        )}
                    >
                        <span className="flex min-w-0 items-center gap-3">
                            <UserAvatar user={member} />
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-medium">
                                    {member.name}
                                </span>
                                <span className="block truncate text-sm text-muted-foreground">
                                    {member.email}
                                </span>
                            </span>
                        </span>

                        {value === member.id && (
                            <Check className="size-4 shrink-0 text-muted-foreground" />
                        )}
                    </button>
                ))}

                {visibleMembers.length === 0 && (
                    <p className="py-4 text-center text-sm text-muted-foreground">
                        {members.length === 0
                            ? 'No members yet.'
                            : 'No matching project members.'}
                    </p>
                )}
            </div>

            <InputError message={error} />
        </div>
    );
}
