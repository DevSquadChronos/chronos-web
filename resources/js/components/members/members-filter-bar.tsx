import { Search } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { RoleOption } from '@/types/members';

type Props = {
    readonly searchValue: string;
    readonly onSearchChange: (value: string) => void;
    readonly searchPlaceholder: string;
    readonly roleValue: string | null;
    readonly onRoleChange: (role: string) => void;
    readonly roles: RoleOption[];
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
    statusValue,
    onStatusChange,
    statusOptions,
    statusAllLabel,
    statusIncludesAll = true,
}: Props) {
    const { t } = useTranslation();
    const resolvedStatusOptions = statusOptions ?? [
        { value: 'pending', label: t('members.status.pending') },
        { value: 'expired', label: t('members.status.expired') },
    ];
    const resolvedStatusAllLabel =
        statusAllLabel ?? t('members.filters.allStatuses');

    return (
        <div className="flex w-full flex-col gap-2 @min-[640px]:w-auto @min-[640px]:flex-row @min-[640px]:flex-wrap @min-[640px]:items-center">
            <Select value={roleValue ?? 'all'} onValueChange={onRoleChange}>
                <SelectTrigger
                    size="sm"
                    className={cn(
                        'w-full @min-[640px]:w-44 @min-[640px]:shrink-0',
                        (roleValue ?? 'all') === 'all' && 'text-slate-400',
                    )}
                >
                    <SelectValue placeholder={t('members.filters.allRoles')} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">
                        {t('members.filters.allRoles')}
                    </SelectItem>
                    {roles.map((role) => (
                        <SelectItem key={role.value} value={role.value}>
                            {role.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {onStatusChange && (
                <Select
                    value={statusValue ?? 'all'}
                    onValueChange={onStatusChange}
                >
                    <SelectTrigger
                        size="sm"
                        className={cn(
                            'w-full @min-[640px]:w-44 @min-[640px]:shrink-0',
                            (statusValue ?? 'all') === 'all' &&
                                'text-slate-400',
                        )}
                    >
                        <SelectValue placeholder={resolvedStatusAllLabel} />
                    </SelectTrigger>
                    <SelectContent>
                        {statusIncludesAll && (
                            <SelectItem value="all">
                                {resolvedStatusAllLabel}
                            </SelectItem>
                        )}
                        {resolvedStatusOptions.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
            <Input
                size="sm"
                icon={<Search />}
                placeholder={searchPlaceholder}
                value={searchValue}
                onChange={(event) => onSearchChange(event.target.value)}
                className="w-full @min-[640px]:w-64 @min-[640px]:shrink-0"
            />
        </div>
    );
}
