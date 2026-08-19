import { FolderKanban, MoreHorizontal, Pencil } from 'lucide-react';
import PaginationFooter from '@/components/pagination-footer';
import SortableDateHeader from '@/components/sortable-date-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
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
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly onCreate: () => void;
    readonly onEdit: (project: Project) => void;
};

const ONLY = ['projects', 'filters'];

export default function ProjectsTable({
    projects,
    filters,
    onCreate,
    onEdit,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => updateQuery({ search: value || null }, 'page', ONLY),
    );

    function toggleSort() {
        updateQuery({ sort: nextSortDirection(filters.sort) }, 'page', ONLY);
    }

    const hasSearch = Boolean(filters.search);

    if (projects.data.length === 0 && !hasSearch) {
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
                </div>

                {projects.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No projects match this search.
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
                                            <span
                                                className="block max-w-56 truncate"
                                                title={project.name}
                                            >
                                                {project.name}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            <span
                                                className="block max-w-96 truncate"
                                                title={
                                                    project.description ??
                                                    undefined
                                                }
                                            >
                                                {project.description ?? '—'}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            No members yet
                                        </TableCell>
                                        <TableCell>
                                            <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                                Active
                                            </span>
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
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onEdit(project)
                                                        }
                                                    >
                                                        <Pencil />
                                                        Edit project
                                                    </DropdownMenuItem>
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
