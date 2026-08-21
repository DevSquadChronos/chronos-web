import { Settings2, ShieldCheck, Trash2, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

const PERMISSION_ICONS: Record<string, LucideIcon> = {
    'manage organization': Settings2,
    'manage members': Users,
    'manage roles': ShieldCheck,
    'delete organization': Trash2,
};

export function getPermissionIcon(key: string): LucideIcon {
    return PERMISSION_ICONS[key] ?? ShieldCheck;
}
