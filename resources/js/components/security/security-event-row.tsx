import { useState } from 'react';
import ExpandButton from '@/components/expand-button';
import SecurityEventDetails from '@/components/security/security-event-details';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import UserAvatar from '@/components/user-avatar';
import {
    SEVERITY_BADGES,
    STATUS_BADGES,
    TYPE_BADGES,
    formatEventTime,
} from '@/lib/security';
import type { SecurityEventRow as SecurityEvent } from '@/types/security';

export const SECURITY_COLUMNS = 7;

type Props = {
    readonly event: SecurityEvent;
    readonly timezone: string;
};

export default function SecurityEventRow({ event, timezone }: Props) {
    const [expanded, setExpanded] = useState(false);
    const severity = SEVERITY_BADGES[event.severity];
    const status = STATUS_BADGES[event.status];
    const type = TYPE_BADGES[event.type];
    const TypeIcon = type.icon;
    const panelId = `security-event-${event.id}-details`;

    return (
        <>
            <TableRow className="h-[60px] hover:bg-accent/60">
                <TableCell className="py-3">
                    <ExpandButton
                        panelId={panelId}
                        expanded={expanded}
                        label={event.title}
                        onToggle={() => setExpanded((open) => !open)}
                    />
                </TableCell>
                <TableCell className="py-3 text-sm/5 font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                    <time dateTime={event.startedAt}>
                        {formatEventTime(event.startedAt, timezone)}
                    </time>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant={severity.variant}>{severity.label}</Badge>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant="tint" className="max-w-full">
                        <TypeIcon aria-hidden="true" />
                        <span className="truncate">{type.label}</span>
                    </Badge>
                </TableCell>
                <TableCell className="py-3">
                    <TruncatedText
                        text={event.title}
                        className="truncate text-sm/5 font-semibold text-foreground"
                    />
                </TableCell>
                <TableCell className="py-3">
                    <div className="flex min-w-0 items-center gap-2">
                        <UserAvatar user={event.person} size="sm" />
                        <TruncatedText
                            text={event.person.name}
                            className="truncate text-sm/5 font-medium text-foreground"
                        />
                    </div>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant={status.variant}>{status.label}</Badge>
                </TableCell>
            </TableRow>
            {expanded && (
                <TableRow
                    id={panelId}
                    className="bg-muted/40 hover:bg-muted/40"
                >
                    <TableCell
                        colSpan={SECURITY_COLUMNS}
                        className="@container py-4 pl-14"
                    >
                        <SecurityEventDetails
                            event={event}
                            timezone={timezone}
                        />
                    </TableCell>
                </TableRow>
            )}
        </>
    );
}
