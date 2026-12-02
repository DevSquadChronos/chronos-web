import { ExternalLink } from 'lucide-react';
import TrackedTime from '@/components/projects/tracked-time';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { JiraTaskRow as JiraTaskRowData } from '@/types/tasks';

type Props = {
    readonly task: JiraTaskRowData;
    readonly siteUrl: string;
    readonly isMuted?: boolean;
};

export default function JiraTaskRow({ task, siteUrl, isMuted = false }: Props) {
    return (
        <li className="flex items-center gap-2 px-2 py-2.5">
            <a
                href={`${siteUrl}/browse/${encodeURIComponent(task.key)}`}
                target="_blank"
                rel="noopener noreferrer"
                className="shrink-0 rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                title={`Open ${task.key} in Jira`}
            >
                <ExternalLink aria-hidden="true" className="size-4" />
                <span className="sr-only">{`Open ${task.key} in Jira`}</span>
            </a>

            <Badge variant="primary" className="shrink-0 font-mono">
                {task.key}
            </Badge>

            <p
                className={cn(
                    'min-w-0 flex-1 text-sm font-medium',
                    isMuted && 'text-muted-foreground',
                )}
            >
                <TruncatedText text={task.title} />
            </p>

            {task.epicName !== null && (
                <Badge
                    variant="tint"
                    className="max-w-40 shrink-0 @max-[640px]:hidden"
                    title={`Epic: ${task.epicName}`}
                >
                    <span className="truncate">{task.epicName}</span>
                </Badge>
            )}

            <TrackedTime seconds={task.trackedSeconds} />

            <Badge
                variant="neutral"
                className="shrink-0"
                title="Story points (from Jira)"
            >
                {task.storyPoints === null ? '—' : `${task.storyPoints} pts`}
            </Badge>
        </li>
    );
}
