import { Search } from 'lucide-react';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { AlertStatusFilter, AlertTypeValue } from '@/types/alerts';

const STATUS_OPTIONS: { value: AlertStatusFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'paused', label: 'Paused' },
];

const TYPE_OPTIONS: { value: AlertTypeValue; label: string }[] = [
    { value: 'hourly', label: 'Hours on a task' },
    { value: 'estimate', label: 'Task estimate' },
    { value: 'idle', label: 'Idle time' },
];

const ANY_TYPE = 'all';

type Props = {
    readonly status: AlertStatusFilter;
    readonly onStatusChange: (status: AlertStatusFilter) => void;
    readonly type: AlertTypeValue | null;
    readonly onTypeChange: (type: AlertTypeValue | null) => void;
    readonly search: string;
    readonly onSearchChange: (search: string) => void;
};

export default function AlertsToolbar({
    status,
    onStatusChange,
    type,
    onTypeChange,
    search,
    onSearchChange,
}: Props) {
    return (
        <div
            role="toolbar"
            aria-label="Alert filters"
            className="flex flex-wrap items-center gap-3"
        >
            <Tabs
                value={status}
                onValueChange={(value) =>
                    onStatusChange(value as AlertStatusFilter)
                }
                className="w-full max-w-full sm:w-auto"
            >
                <TabsList
                    aria-label="Alert status"
                    className={cn(SEGMENTED_LIST_CLASSES, 'w-full sm:w-fit')}
                >
                    {STATUS_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={cn(
                                SEGMENTED_TRIGGER_CLASSES,
                                'flex-1 sm:flex-none',
                            )}
                        >
                            {option.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>

            <div className="flex w-full flex-col gap-3 sm:ms-auto sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                <Select
                    value={type ?? ANY_TYPE}
                    onValueChange={(value) =>
                        onTypeChange(
                            value === ANY_TYPE
                                ? null
                                : (value as AlertTypeValue),
                        )
                    }
                >
                    <SelectTrigger
                        size="sm"
                        aria-label="Alert type"
                        className={cn(
                            'h-[42px] w-full shrink-0 sm:w-[168px]',
                            type === null && 'text-muted-foreground',
                        )}
                    >
                        <SelectValue placeholder="Type" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ANY_TYPE}>Any type</SelectItem>
                        {TYPE_OPTIONS.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <Input
                    size="sm"
                    icon={<Search />}
                    placeholder="Search alerts"
                    aria-label="Search alerts"
                    value={search}
                    onChange={(event) => onSearchChange(event.target.value)}
                    className="w-full max-w-full shrink-0 sm:w-[260px] [&>input]:h-[42px]"
                />
            </div>
        </div>
    );
}
