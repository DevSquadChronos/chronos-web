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
                className="max-w-full"
            >
                <TabsList
                    aria-label="Alert status"
                    className={SEGMENTED_LIST_CLASSES}
                >
                    {STATUS_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={SEGMENTED_TRIGGER_CLASSES}
                        >
                            {option.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </Tabs>

            <div className="ms-auto flex flex-wrap items-center gap-3">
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
                            'h-[42px] w-[168px] shrink-0',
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
                    className="w-[260px] max-w-full shrink-0 [&>input]:h-[42px]"
                />
            </div>
        </div>
    );
}
