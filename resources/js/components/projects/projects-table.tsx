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
import type { Project, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly status: 'active' | 'archived';
    readonly organization: { slug: string };
    readonly onEdit: (project: Project) => void;
    readonly onArchive: (project: Project) => void;
    readonly onRestore: (project: Project) => void;
};

export default function ProjectsTable({
    projects,
    filters,
    status,
    organization,
    onEdit,
    onArchive,
    onRestore,
}: Props) {
    const pageKey = `${status}Page`;
    const only = [`${status}Projects`, `${status}Filters`];

    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) =>
            updateQuery({ [`${status}Search`]: value || null }, pageKey, only),
    );

    function toggleSort() {
        updateQuery(
            { [`${status}Sort`]: nextSortDirection(filters.sort) },
            pageKey,
            only,
        );
    }

    function emptyMessage() {
        if (filters.search) {
            return 'No projects match this search.';
        }

        if (status === 'archived') {
            return 'Nothing archived yet. Archived projects keep their tasks and time entries.';
        }

        return 'No active projects yet.';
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
                                            {project.memberCount > 0
                                                ? `${project.memberCount} member${project.memberCount === 1 ? '' : 's'}`
                                                : 'No members yet'}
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
                                                                onRestore(
                                                                    project,
                                                                )
                                                            }
                                                        >
                                                            <ArchiveRestore />
                                                            Restore project
                                                        </DropdownMenuItem>
                                                    ) : (
                                                        <>
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    onEdit(
                                                                        project,
                                                                    )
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
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <PaginationFooter paginator={projects} only={only} />
                    </>
                )}
            </CardContent>
        </Card>
    );
}
