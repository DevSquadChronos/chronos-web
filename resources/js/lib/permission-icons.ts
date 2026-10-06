import {
    CalendarClock,
    FolderKanban,
    Settings2,
    ShieldCheck,
    Users,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

const PERMISSION_ICONS: Record<string, LucideIcon> = {
    'manage organization': Settings2,
    'manage members': Users,
    'manage roles': ShieldCheck,
    'manage projects': FolderKanban,
    'manage team time': CalendarClock,
    'view team screencasts': Video,
};

export function getPermissionIcon(key: string): LucideIcon {
    return PERMISSION_ICONS[key] ?? ShieldCheck;
}
