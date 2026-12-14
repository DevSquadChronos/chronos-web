import { Link } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Eye,
    MoreHorizontal,
    Pencil,
    SearchX,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import PaginationFooter from '@/components/pagination-footer';
import TruncatedText from '@/components/truncated-text';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import UserAvatar from '@/components/user-avatar';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { updateQuery } from '@/lib/query-string';
import { cn } from '@/lib/utils';
import { show } from '@/routes/projects';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

const RELOAD_ONLY = ['projects', 'filters', 'counts', 'managerOptions'];
const COLUMN_COUNT = 6;
const MEMBER_PREVIEW_LIMIT = 4;

const PILL_CLASSES =
    'inline-flex h-5 items-center gap-1.5 rounded-full px-1.5 text-xs/4 font-bold tracking-[0.08em] whitespace-nowrap uppercase';
const SQUIRCLE_CLASSES = 'rounded-[9px]';
const STACK_ITEM_CLASSES =
    'relative inline-flex rounded-[9px] ring-2 ring-card motion-safe:[transition:margin_180ms_cubic-bezier(0.2,0,0.2,1),translate_120ms_cubic-bezier(0.2,0,0.2,1)]';
const STACK_OFFSET_CLASSES =
    '-ml-[5px] group-focus-within/stack:ml-1 group-hover/stack:ml-1';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly organization: { slug: string };
    readonly onEdit: (project: Project) => void;
    readonly onArchive: (project: Project) => void;
    readonly onRestore: (project: Project) => void;
};

function StatusBadge({ status }: { readonly status: Project['status'] }) {
    const { t } = useTranslation();

    return status === 'active' ? (
        <span
            className={cn(
                PILL_CLASSES,
                'bg-success/10 text-success dark:bg-success/14',
            )}
        >
            <span className="size-1.5 rounded-full bg-current" />
            {t('Active', { context: 'status' })}
        </span>
    ) : (
        <span className={cn(PILL_CLASSES, 'bg-secondary text-body')}>
            <span className="size-1.5 rounded-full bg-current" />
            {t('Archived', { context: 'status' })}
        </span>
    );
}

function MemberStack({ project }: { readonly project: Project }) {
    const { t } = useTranslation();

    if (project.memberCount === 0) {
        return (
            <span className="text-muted-foreground">{t('No members yet')}</span>
        );
    }

    const visible = project.members.slice(0, MEMBER_PREVIEW_LIMIT);
    const hidden = project.members.slice(MEMBER_PREVIEW_LIMIT);
    const overflow = project.memberCount - visible.length;

    return (
        <span
            role="group"
            aria-label={t('{{count}} members', {
                count: project.memberCount,
            })}
            className="group/stack isolate inline-flex items-center"
        >
            {visible.map((member, index) => (
                <Tooltip key={member.id}>
                    <TooltipTrigger asChild>
                        <span
                            className={cn(
                                STACK_ITEM_CLASSES,
                                'hover:z-10 hover:-translate-y-[3px]',
                                index > 0 && STACK_OFFSET_CLASSES,
                            )}
                        >
                            <UserAvatar
                                user={member}
                                className={cn('size-6', SQUIRCLE_CLASSES)}
                                fallbackClassName={cn(
                                    'text-[10px]/[10px]',
                                    SQUIRCLE_CLASSES,
                                    AVATAR_INITIALS_CLASSES,
                                )}
                            />
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>{member.name}</TooltipContent>
                </Tooltip>
            ))}
            {overflow > 0 && (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <button
                            type="button"
                            aria-label={t('{{count}} more members: {{names}}', {
                                count: overflow,
                                names: hidden
                                    .map((member) => member.name)
                                    .join(', '),
                            })}
                            className={cn(
                                STACK_ITEM_CLASSES,
                                STACK_OFFSET_CLASSES,
                                'size-6 items-center justify-center bg-secondary text-[10px]/[10px] font-bold text-body',
                            )}
                        >
                            +{overflow}
                        </button>
                    </TooltipTrigger>
                    <TooltipContent className="max-w-60">
                        {hidden.map((member) => member.name).join(', ')}
                    </TooltipContent>
                </Tooltip>
            )}
        </span>
    );
}

function ManagerCell({ managers }: { readonly managers: Project['managers'] }) {
    const { t } = useTranslation();
    const [manager, ...others] = managers;

    if (!manager) {
        return <span className="text-muted-foreground">{t('Unassigned')}</span>;
    }

    return (
        <span className="flex min-w-0 items-center gap-2">
            <UserAvatar
                user={manager}
                className={cn('size-7', SQUIRCLE_CLASSES)}
                fallbackClassName={cn(
                    'text-[11px]/[11px]',
                    SQUIRCLE_CLASSES,
                    AVATAR_INITIALS_CLASSES,
                )}
            />
            <span className="truncate text-foreground">{manager.name}</span>
            {others.length > 0 && (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <button
                            type="button"
                            className={cn(
                                PILL_CLASSES,
                                'shrink-0 bg-secondary tracking-normal text-body normal-case',
                            )}
                        >
                            +{others.length}
                            <span className="sr-only">
                                {' '}
                                {t('more managers: {{names}}', {
                                    count: others.length,
                                    names: others
                                        .map((other) => other.name)
                                        .join(', '),
                                })}
                            </span>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent>
                        {managers.map((each) => each.name).join(', ')}
                    </TooltipContent>
                </Tooltip>
            )}
        </span>
    );
}

export default function ProjectsTable({
    projects,
    filters,
    organization,
    onEdit,
    onArchive,
    onRestore,
}: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();
    const isFiltered =
        Boolean(filters.search) ||
        filters.members.length > 0 ||
        filters.manager !== null;

    function clearFilters() {
        updateQuery(
            { tab: null, manager: null, members: null, search: null },
            'page',
            RELOAD_ONLY,
        );
    }

    function emptyMessage() {
        if (isFiltered) {
            return t('Try another status, manager or search.');
        }

        if (filters.tab === 'archived') {
            return t(
                'Nothing archived yet. Archived projects keep their tasks and time entries.',
            );
        }

        return t('No active projects yet.');
    }

    return (
        <Table
            className="min-w-[960px] table-fixed"
            footer={
                <PaginationFooter paginator={projects} only={RELOAD_ONLY} />
            }
        >
            <caption className="sr-only">{t('Projects')}</caption>
            <colgroup>
                <col className="w-[35%]" />
                <col className="w-[21%]" />
                <col className="w-[15%]" />
                <col className="w-[17%]" />
                <col className="w-[12%]" />
                <col className="w-16" />
            </colgroup>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('Project')}</TableHead>
                    <TableHead>{t('Manager')}</TableHead>
                    <TableHead>{t('Progress')}</TableHead>
                    <TableHead>{t('Members')}</TableHead>
                    <TableHead>{t('Status')}</TableHead>
                    <TableHead>
                        <span className="sr-only">{t('Actions')}</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {projects.data.length === 0 ? (
                    <TableEmpty colSpan={COLUMN_COUNT}>
                        <span className="flex size-12 items-center justify-center rounded-full bg-secondary text-muted-foreground">
                            <SearchX className="size-5" />
                        </span>
                        <div className="flex flex-col gap-1">
                            <p className="text-base font-bold text-foreground">
                                {isFiltered
                                    ? t('No projects match')
                                    : t('Nothing here')}
                            </p>
                            <p className="text-sm font-medium text-muted-foreground">
                                {emptyMessage()}
                            </p>
                        </div>
                        {(isFiltered || filters.tab !== 'all') && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-body"
                                onClick={clearFilters}
                            >
                                {t('Clear filters')}
                            </Button>
                        )}
                    </TableEmpty>
                ) : (
                    projects.data.map((project) => (
                        <TableRow key={project.id}>
                            <TableCell>
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <TruncatedText
                                        text={project.name}
                                        className="truncate text-sm/5 font-semibold text-foreground"
                                    />
                                    <TruncatedText
                                        text={
                                            project.description ??
                                            t('No description')
                                        }
                                        className="truncate text-muted-foreground"
                                    />
                                </span>
                            </TableCell>
                            <TableCell>
                                <ManagerCell managers={project.managers} />
                            </TableCell>
                            <TableCell>
                                {project.taskCount === 0 ? (
                                    <span
                                        className={cn(
                                            PILL_CLASSES,
                                            'bg-secondary text-body',
                                        )}
                                    >
                                        {t('No tasks')}
                                    </span>
                                ) : (
                                    <span className="flex min-w-20 flex-col gap-1.5">
                                        <span className="text-muted-foreground">
                                            {t('{{done}}/{{total}} done', {
                                                done: number(
                                                    project.doneTaskCount,
                                                ),
                                                total: number(
                                                    project.taskCount,
                                                ),
                                            })}
                                        </span>
                                        <span
                                            role="progressbar"
                                            aria-label={t('{{name}} progress', {
                                                name: project.name,
                                            })}
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                            aria-valuenow={
                                                project.progressPercent
                                            }
                                            className="h-1.5 overflow-hidden rounded-full bg-secondary"
                                        >
                                            <span
                                                className="block h-full rounded-full bg-primary"
                                                style={{
                                                    width: `${project.progressPercent}%`,
                                                }}
                                            />
                                        </span>
                                    </span>
                                )}
                            </TableCell>
                            <TableCell>
                                <MemberStack project={project} />
                            </TableCell>
                            <TableCell>
                                <StatusBadge status={project.status} />
                            </TableCell>
                            <TableCell className="text-right">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            className="text-body"
                                        >
                                            <MoreHorizontal />
                                            <span className="sr-only">
                                                {t(
                                                    'Open actions for {{name}}',
                                                    {
                                                        name: project.name,
                                                    },
                                                )}
                                            </span>
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <Link
                                            href={show.url({
                                                organization: organization.slug,
                                                project: project.id,
                                            })}
                                        >
                                            <DropdownMenuItem>
                                                <Eye />
                                                {t('View project')}
                                            </DropdownMenuItem>
                                        </Link>
                                        {project.isArchived ? (
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    onRestore(project)
                                                }
                                            >
                                                <ArchiveRestore />
                                                {t('Restore project')}
                                            </DropdownMenuItem>
                                        ) : (
                                            <>
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        onEdit(project)
                                                    }
                                                >
                                                    <Pencil />
                                                    {t('Edit project')}
                                                </DropdownMenuItem>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        onArchive(project)
                                                    }
                                                >
                                                    <Archive />
                                                    {t('Archive project')}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
