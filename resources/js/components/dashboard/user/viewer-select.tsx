import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { UserDashboardViewer } from '@/types/user-dashboard';

type Props = {
    readonly viewer: Readonly<UserDashboardViewer>;
};

export default function ViewerSelect({ viewer }: Props) {
    return (
        <Select value={String(viewer.id)}>
            <SelectTrigger size="sm" aria-label="User" className="h-9 w-50">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={String(viewer.id)}>{viewer.name}</SelectItem>
            </SelectContent>
        </Select>
    );
}
