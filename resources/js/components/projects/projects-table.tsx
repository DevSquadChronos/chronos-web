import { Link } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Eye,
    MoreHorizontal,
    Pencil,
} from 'lucide-react';
import PaginationFooter from '@/components/pagination-footer';
import SortableDateHeader from '@/components/sortable-date-header';
import { AvatarLabelGroup } from '@/components/ui/avatars';
import { Badge } from '@/components/ui/badge';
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
import { UserCoins } from '@/components/ui/user-coins';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { show } from '@/routes/projects';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

const RELOAD_ONLY = ['projects', 'filters', 'counts'];
const COLUMN_COUNT = 7;

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly organization: { slug: string };
    readonly onEdit: (project: Project) => void;
    readonly onArchive: (project: Project) => void;
    readonly onRestore: (project: Project) => void;
};

export default function ProjectsTable({
    projects,
    filters,
    organization,
    onEdit,
    onArchive,
    onRestore,
}: Props) {
    function toggleSort() {
        updateQuery(
            { sort: nextSortDirection(filters.sort) },
            'page',
            RELOAD_ONLY,
        );
    }

    function emptyMessage() {
        if (filters.search || filters.manager || filters.members.length > 0) {
            return 'No projects match this search.';
        }

        if (filters.tab === 'archived') {
            return 'Nothing archived yet. Archived projects keep their tasks and time entries.';
        }

        return 'No active projects yet.';
    }

    return (
        <>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Project</TableHead>
                        <TableHead>Manager</TableHead>
                        <TableHead>Progress</TableHead>
                        <TableHead>Members</TableHead>
                        <TableHead>Status</TableHead>
                        <SortableDateHeader
                            label="Created"
                            direction={filters.sort}
                            onToggle={toggleSort}
                        />
                        <TableHead className="w-9" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {projects.data.length === 0 ? (
                        <TableEmpty colSpan={COLUMN_COUNT}>
                            {emptyMessage()}
                        </TableEmpty>
                    ) : (
                        projects.data.map((project) => (
                            <TableRow key={project.id}>
                                <TableCell className="font-medium">
                                    <span
                                        className="block max-w-56 truncate"
                                        title={project.name}
                                    >
                                        {project.name}
                                    </span>
                                    <span
                                        className="block max-w-56 truncate text-xs text-muted-foreground"
                                        title={project.description ?? undefined}
                                    >
                                        {project.description ?? '—'}
                                    </span>
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {project.manager ? (
                                        <AvatarLabelGroup
                                            user={project.manager}
                                        />
                                    ) : (
                                        'Unassigned'
                                    )}
                                </TableCell>
                                <TableCell>
                                    <div className="flex flex-col gap-1">
                                        <span className="text-xs text-muted-foreground">
                                            {project.progress.completed}/
                                            {project.progress.total} done
                                        </span>
                                        <div className="h-1.5 w-20 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full bg-indigo-700 dark:bg-indigo-400"
                                                style={{
                                                    width:
                                                        project.progress.total >
                                                        0
                                                            ? `${Math.round((project.progress.completed / project.progress.total) * 100)}%`
                                                            : '0%',
                                                }}
                                            />
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <UserCoins
                                        members={project.members}
                                        total={project.memberCount}
                                    />
                                </TableCell>
                                <TableCell>
                                    {project.status === 'active' ? (
                                        <Badge variant="green">Active</Badge>
                                    ) : (
                                        <Badge variant="neutral">
                                            Archived
                                        </Badge>
                                    )}
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {project.createdAt}
                                </TableCell>
                                <TableCell className="text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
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
                                                            onArchive(project)
                                                        }
                                                    >
                                                        <Archive />
                                                        Archive project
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
            <PaginationFooter paginator={projects} only={RELOAD_ONLY} />
        </>
    );
}
