import {
    BellRing,
    CalendarClock,
    ChartColumn,
    FolderKanban,
    LayoutDashboard,
    Settings2,
    ShieldCheck,
    UserRound,
    UserRoundX,
    Users,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

const PERMISSION_ICONS: Record<string, LucideIcon> = {
    'manage organization': Settings2,
    'manage members': Users,
    'deactivate members': UserRoundX,
    'manage roles': ShieldCheck,
    'manage projects': FolderKanban,
    'manage alerts': BellRing,
    'manage team time': CalendarClock,
    'view team screencasts': Video,
    'view admin dashboard': LayoutDashboard,
    'view team dashboard': ChartColumn,
    'view user dashboard': UserRound,
};

export function getPermissionIcon(key: string): LucideIcon {
    return PERMISSION_ICONS[key] ?? ShieldCheck;
}
