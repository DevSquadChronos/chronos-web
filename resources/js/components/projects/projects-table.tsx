import { Link } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Eye,
    MoreHorizontal,
    Pencil,
    SearchX,
} from 'lucide-react';
import PaginationFooter from '@/components/pagination-footer';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import UserAvatar from '@/components/user-avatar';
import { AVATAR_INITIALS_CLASSES } from '@/lib/dashboard';
import { updateQuery } from '@/lib/query-string';
import { cn } from '@/lib/utils';
import { show } from '@/routes/projects';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

const RELOAD_ONLY = ['projects', 'filters', 'counts', 'managerOptions'];
const COLUMN_COUNT = 6;
const MEMBER_PREVIEW_LIMIT = 4;

const HEAD_CLASSES =
    'px-3 text-left text-xs/4 font-bold tracking-[0.04em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';
const TABLE_BAND_CLASSES =
    '[--band-end:var(--color-oxford)] [--band-glow:rgb(122_52_173/0.55)] [background:radial-gradient(60%_260%_at_0_0,var(--band-glow),transparent_60%)_0_0/100%_2.75rem_no-repeat,linear-gradient(180deg,#140b2e,var(--band-end))_0_0/100%_2.75rem_no-repeat] dark:[--band-end:#0b1122] dark:[--band-glow:rgb(122_52_173/0.45)]';
const CELL_CLASSES = 'px-3 first:pl-6 last:pr-6';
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
    return status === 'active' ? (
        <span
            className={cn(
                PILL_CLASSES,
                'bg-success/10 text-success dark:bg-success/14',
            )}
        >
            <span className="size-1.5 rounded-full bg-current" />
            Active
        </span>
    ) : (
        <span className={cn(PILL_CLASSES, 'bg-secondary text-body')}>
            <span className="size-1.5 rounded-full bg-current" />
            Archived
        </span>
    );
}

function MemberStack({ project }: { readonly project: Project }) {
    if (project.memberCount === 0) {
        return <span className="text-muted-foreground">No members yet</span>;
    }

    const visible = project.members.slice(0, MEMBER_PREVIEW_LIMIT);
    const hidden = project.members.slice(MEMBER_PREVIEW_LIMIT);
    const overflow = project.memberCount - visible.length;

    return (
        <span
            role="group"
            aria-label={`${project.memberCount} members`}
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
                            aria-label={`${overflow} more members: ${hidden.map((member) => member.name).join(', ')}`}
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
    const [manager, ...others] = managers;

    if (!manager) {
        return <span className="text-muted-foreground">Unassigned</span>;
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
                                {` more managers: ${others.map((other) => other.name).join(', ')}`}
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
            return 'Try another status, manager or search.';
        }

        if (filters.tab === 'archived') {
            return 'Nothing archived yet. Archived projects keep their tasks and time entries.';
        }

        return 'No active projects yet.';
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="overflow-x-auto">
                <table
                    className={cn(
                        'w-full min-w-[960px] table-fixed text-[13px]/[18px] font-medium text-body',
                        TABLE_BAND_CLASSES,
                    )}
                >
                    <caption className="sr-only">Projects</caption>
                    <colgroup>
                        <col className="w-[35%]" />
                        <col className="w-[21%]" />
                        <col className="w-[15%]" />
                        <col className="w-[17%]" />
                        <col className="w-[12%]" />
                        <col className="w-16" />
                    </colgroup>
                    <thead>
                        <tr className="h-11">
                            <th scope="col" className={HEAD_CLASSES}>
                                Project
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Manager
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Progress
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Members
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Status
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {projects.data.length === 0 ? (
                            <tr>
                                <td colSpan={COLUMN_COUNT}>
                                    <div className="flex flex-col items-center gap-4 rounded-2xl border border-dashed border-border px-6 py-12 text-center">
                                        <span className="flex size-12 items-center justify-center rounded-full bg-secondary text-muted-foreground">
                                            <SearchX className="size-5" />
                                        </span>
                                        <div className="flex flex-col gap-1">
                                            <p className="text-base font-bold text-foreground">
                                                {isFiltered
                                                    ? 'No projects match'
                                                    : 'Nothing here'}
                                            </p>
                                            <p className="text-sm font-medium text-muted-foreground">
                                                {emptyMessage()}
                                            </p>
                                        </div>
                                        {(isFiltered ||
                                            filters.tab !== 'all') && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-body"
                                                onClick={clearFilters}
                                            >
                                                Clear filters
                                            </Button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ) : (
                            projects.data.map((project) => (
                                <tr
                                    key={project.id}
                                    className="h-[69px] border-b border-divider even:bg-secondary/45 dark:even:bg-white/[0.024]"
                                >
                                    <td className={CELL_CLASSES}>
                                        <span className="flex min-w-0 flex-col gap-0.5">
                                            <span
                                                className="truncate text-sm/5 font-semibold text-foreground"
                                                title={project.name}
                                            >
                                                {project.name}
                                            </span>
                                            <span
                                                className="truncate text-muted-foreground"
                                                title={
                                                    project.description ??
                                                    undefined
                                                }
                                            >
                                                {project.description ??
                                                    'No description'}
                                            </span>
                                        </span>
                                    </td>
                                    <td className={CELL_CLASSES}>
                                        <ManagerCell
                                            managers={project.managers}
                                        />
                                    </td>
                                    <td className={CELL_CLASSES}>
                                        {project.taskCount === 0 ? (
                                            <span
                                                className={cn(
                                                    PILL_CLASSES,
                                                    'bg-secondary text-body',
                                                )}
                                            >
                                                No tasks
                                            </span>
                                        ) : (
                                            <span className="flex w-20 flex-col gap-1.5">
                                                <span className="text-muted-foreground">
                                                    {`${project.doneTaskCount}/${project.taskCount} done`}
                                                </span>
                                                <span
                                                    role="progressbar"
                                                    aria-label={`${project.name} progress`}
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
                                    </td>
                                    <td className={CELL_CLASSES}>
                                        <MemberStack project={project} />
                                    </td>
                                    <td className={CELL_CLASSES}>
                                        <StatusBadge status={project.status} />
                                    </td>
                                    <td
                                        className={cn(
                                            CELL_CLASSES,
                                            'text-right',
                                        )}
                                    >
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
                                                        {`Open actions for ${project.name}`}
                                                    </span>
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <Link
                                                    href={show.url({
                                                        organization:
                                                            organization.slug,
                                                        project: project.id,
                                                    })}
                                                >
                                                    <DropdownMenuItem>
                                                        <Eye />
                                                        View project
                                                    </DropdownMenuItem>
                                                </Link>
                                                {project.isArchived ? (
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onRestore(project)
                                                        }
                                                    >
                                                        <ArchiveRestore />
                                                        Restore project
                                                    </DropdownMenuItem>
                                                ) : (
                                                    <>
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                onEdit(project)
                                                            }
                                                        >
                                                            <Pencil />
                                                            Edit project
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                onArchive(
                                                                    project,
                                                                )
                                                            }
                                                        >
                                                            <Archive />
                                                            Archive project
                                                        </DropdownMenuItem>
                                                    </>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
            <PaginationFooter paginator={projects} only={RELOAD_ONLY} />
        </div>
    );
}
