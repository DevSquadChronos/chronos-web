import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { RoleOption } from '@/types/members';

type Props = {
    readonly searchValue: string;
    readonly onSearchChange: (value: string) => void;
    readonly searchPlaceholder: string;
    readonly roleValue: string | null;
    readonly onRoleChange: (role: string) => void;
    readonly roles: RoleOption[];
    readonly invitedByValue?: string;
    readonly onInvitedByChange?: (value: string) => void;
};

export default function MembersFilterBar({
    searchValue,
    onSearchChange,
    searchPlaceholder,
    roleValue,
    onRoleChange,
    roles,
    invitedByValue,
    onInvitedByChange,
}: Props) {
    return (
        <div className="mb-4 flex flex-wrap items-center gap-2">
            <Input
                placeholder={searchPlaceholder}
                value={searchValue}
                onChange={(event) => onSearchChange(event.target.value)}
                className="max-w-xs"
            />
            <Select value={roleValue ?? 'all'} onValueChange={onRoleChange}>
                <SelectTrigger className="w-44">
                    <SelectValue placeholder="All roles" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All roles</SelectItem>
                    {roles.map((role) => (
                        <SelectItem key={role.value} value={role.value}>
                            {role.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {onInvitedByChange && (
                <Input
                    placeholder="Invited by"
                    value={invitedByValue ?? ''}
                    onChange={(event) => onInvitedByChange(event.target.value)}
                    className="max-w-xs"
                />
            )}
        </div>
    );
}
