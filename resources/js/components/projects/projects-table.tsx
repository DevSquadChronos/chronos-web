import { Link } from '@inertiajs/react';
import {
    Archive,
    Eye,
    FolderKanban,
    MoreHorizontal,
    Pencil,
} from 'lucide-react';
import PaginationFooter from '@/components/pagination-footer';
import SortableDateHeader from '@/components/sortable-date-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { show } from '@/routes/projects';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectCounts, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly counts: ProjectCounts;
    readonly organization: { slug: string };
    readonly onCreate: () => void;
    readonly onEdit: (project: Project) => void;
    readonly onArchive: (project: Project) => void;
};

const ONLY = ['projects', 'filters', 'counts'];

export default function ProjectsTable({
    projects,
    filters,
    counts,
    organization,
    onCreate,
    onEdit,
    onArchive,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => updateQuery({ search: value || null }, 'page', ONLY),
    );

    function toggleSort() {
        updateQuery({ sort: nextSortDirection(filters.sort) }, 'page', ONLY);
    }

    function changeStatus(status: string) {
        updateQuery(
            { status: status === 'active' ? null : status },
            'page',
            ONLY,
        );
    }

    const hasSearch = Boolean(filters.search);

    /**
     * Only the truly empty organization gets the full-bleed empty state. Once
     * a project exists the toolbar always renders, so a filter that matches
     * nothing can still be changed back.
     */
    if (counts.active + counts.archived === 0 && !hasSearch) {
        return (
            <Card>
                <CardContent>
                    <div className="flex flex-col items-center gap-1 py-11 text-center">
                        <div className="mb-1.5 flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <FolderKanban className="size-5" />
                        </div>
                        <p className="font-semibold">No projects yet</p>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            Create your first project to give the team something
                            to track time against.
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-3"
                            onClick={onCreate}
                        >
                            New project
                        </Button>
                    </div>
                </CardContent>
            </Card>
        );
    }

    function emptyMessage() {
        if (hasSearch) {
            return 'No projects match this search.';
        }

        if (filters.status === 'archived') {
            return 'Nothing archived yet. Archived projects keep their tasks and time entries.';
        }

        return 'No active projects. Switch the filter to see the archived ones.';
    }

    return (
        <Card>
            <CardContent>
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    <Input
                        placeholder="Search projects"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="max-w-xs"
                    />
                    <Select value={filters.status} onValueChange={changeStatus}>
                        <SelectTrigger className="w-44">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="active">
                                Active ({counts.active})
                            </SelectItem>
                            <SelectItem value="archived">
                                Archived ({counts.archived})
                            </SelectItem>
                            <SelectItem value="all">
                                All ({counts.active + counts.archived})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {projects.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {emptyMessage()}
                    </p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Description</TableHead>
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
                                {projects.data.map((project) => (
                                    <TableRow key={project.id}>
                                        <TableCell className="font-medium">
                                            {project.name}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {project.description ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {project.memberCount > 0
                                                ? `${project.memberCount} member${project.memberCount === 1 ? '' : 's'}`
                                                : 'No members yet'}
                                        </TableCell>
                                        <TableCell>
                                            {project.isArchived ? (
                                                <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                                                    Archived
                                                </span>
                                            ) : (
                                                <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                                    Active
                                                </span>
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
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onEdit(project)
                                                        }
                                                    >
                                                        <Pencil />
                                                        Edit project
                                                    </DropdownMenuItem>
                                                    {!project.isArchived && (
                                                        <>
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
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <PaginationFooter
                            paginator={projects}
                            only={['projects']}
                        />
                    </>
                )}
            </CardContent>
        </Card>
    );
}
