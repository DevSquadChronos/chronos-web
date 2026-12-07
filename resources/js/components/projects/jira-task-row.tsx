import { ExternalLink } from 'lucide-react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();

    return (
        <li className="flex items-center gap-2 px-2 py-2.5">
            <a
                href={`${siteUrl}/browse/${encodeURIComponent(task.key)}`}
                target="_blank"
                rel="noopener noreferrer"
                className="shrink-0 rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                title={t('Open {{key}} in Jira', { key: task.key })}
            >
                <ExternalLink aria-hidden="true" className="size-4" />
                <span className="sr-only">
                    {t('Open {{key}} in Jira', { key: task.key })}
                </span>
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
                    title={t('Epic: {{name}}', { name: task.epicName })}
                >
                    <span className="truncate">{task.epicName}</span>
                </Badge>
            )}

            <TrackedTime seconds={task.trackedSeconds} />

            <Badge
                variant="neutral"
                className="shrink-0"
                title={t('Story points (from Jira)')}
            >
                {task.storyPoints === null
                    ? '—'
                    : t('{{points}} pts', { points: task.storyPoints })}
            </Badge>
        </li>
    );
}
