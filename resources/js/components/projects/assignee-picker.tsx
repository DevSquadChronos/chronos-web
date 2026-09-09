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
    readonly value: number[];
    readonly onChange: (value: number[]) => void;
    readonly error?: string;
    /** Assignees who have since left the project, shown pinned and labeled even though they're not in `members`. */
    readonly staleAssignees?: StaleAssignee[];
};

export default function AssigneePicker({
    id,
    members,
    value,
    onChange,
    error,
    staleAssignees = [],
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

    const selectedStaleMembers = staleAssignees
        .filter((stale) => value.includes(stale.id))
        .map((stale) => ({
            id: stale.id,
            name: stale.name,
            email: 'No longer a project member',
            avatar: stale.avatar,
            joinedAt: null,
        }));

    const visibleMembers = [
        ...selectedStaleMembers.filter(
            (stale) =>
                !matchingMembers.some((member) => member.id === stale.id),
        ),
        ...matchingMembers,
    ];

    function toggle(memberId: number): void {
        onChange(
            value.includes(memberId)
                ? value.filter((selected) => selected !== memberId)
                : [...value, memberId],
        );
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                Assignees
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
                role="group"
                aria-label="Assignees"
                className="max-h-48 space-y-1 overflow-y-auto"
            >
                {visibleMembers.map((member) => (
                    <button
                        key={member.id}
                        type="button"
                        role="checkbox"
                        aria-checked={value.includes(member.id)}
                        onClick={() => toggle(member.id)}
                        className={cn(
                            OPTION_CLASSES,
                            value.includes(member.id) && 'bg-muted',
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

                        {value.includes(member.id) && (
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
