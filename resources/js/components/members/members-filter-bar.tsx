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
    readonly statusValue?: string | null;
    readonly onStatusChange?: (status: string) => void;
    readonly statusOptions?: readonly { value: string; label: string }[];
    readonly statusAllLabel?: string;
    readonly statusIncludesAll?: boolean;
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
    statusValue,
    onStatusChange,
    statusOptions = [
        { value: 'pending', label: 'Pending' },
        { value: 'expired', label: 'Expired' },
    ],
    statusAllLabel = 'All statuses',
    statusIncludesAll = true,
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
            {onStatusChange && (
                <Select
                    value={statusValue ?? 'all'}
                    onValueChange={onStatusChange}
                >
                    <SelectTrigger className="w-44">
                        <SelectValue placeholder={statusAllLabel} />
                    </SelectTrigger>
                    <SelectContent>
                        {statusIncludesAll && (
                            <SelectItem value="all">
                                {statusAllLabel}
                            </SelectItem>
                        )}
                        {statusOptions.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </div>
    );
}
