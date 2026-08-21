import { Link } from '@inertiajs/react';
import { Eye, MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import SortableDateHeader from '@/components/sortable-date-header';
import DeleteTaskTemplateDialog from '@/components/task-templates/delete-task-template-dialog';
import EditTaskTemplateDialog from '@/components/task-templates/edit-task-template-dialog';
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
import { Spinner } from '@/components/ui/spinner';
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
import { edit, show } from '@/routes/task-templates';
import type { Paginator } from '@/types/pagination';
import type {
    TaskTemplate,
    TaskTemplatesFilters,
    TaskTemplateTask,
} from '@/types/task-templates';

type Props = {
    readonly taskTemplates: Paginator<TaskTemplate>;
    readonly filters: TaskTemplatesFilters;
    readonly organization: { slug: string };
};

type EditingTaskTemplate = {
    taskTemplate: TaskTemplate;
    tasks: TaskTemplateTask[];
};

export default function TaskTemplatesTable({
    taskTemplates,
    filters,
    organization,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) =>
            updateQuery({ search: value || null }, 'page', [
                'taskTemplates',
                'filters',
            ]),
    );

    const [editing, setEditing] = useState<EditingTaskTemplate | null>(null);
    const [loadingEditId, setLoadingEditId] = useState<number | null>(null);
    const [deleting, setDeleting] = useState<TaskTemplate | null>(null);

    async function openEdit(taskTemplate: TaskTemplate) {
        setLoadingEditId(taskTemplate.id);

        try {
            const response = await fetch(
                edit.url({
                    organization: organization.slug,
                    taskTemplate: taskTemplate.id,
                }),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error(
                    `Failed to fetch task template for editing: ${response.status}`,
                );
            }

            const data = (await response.json()) as EditingTaskTemplate;

            setEditing(data);
        } catch (error) {
            console.error(error);
            toast.error('Could not open the template for editing.');
        } finally {
            setLoadingEditId(null);
        }
    }

    function toggleSort() {
        updateQuery({ sort: nextSortDirection(filters.sort) }, 'page', [
            'taskTemplates',
            'filters',
        ]);
    }

    return (
        <Card>
            <CardContent>
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    <Input
                        placeholder="Search task templates"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="max-w-xs"
                    />
                </div>

                {taskTemplates.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {filters.search
                            ? 'No task templates match this search.'
                            : 'No task templates yet.'}
                    </p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Description</TableHead>
                                    <TableHead>Tasks</TableHead>
                                    <SortableDateHeader
                                        label="Created"
                                        direction={filters.sort}
                                        onToggle={toggleSort}
                                    />
                                    <TableHead className="w-9" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {taskTemplates.data.map((taskTemplate) => (
                                    <TableRow key={taskTemplate.id}>
                                        <TableCell className="font-medium">
                                            <span
                                                className="block max-w-56 truncate"
                                                title={taskTemplate.name}
                                            >
                                                {taskTemplate.name}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            <span
                                                className="block max-w-96 truncate"
                                                title={
                                                    taskTemplate.description ??
                                                    undefined
                                                }
                                            >
                                                {taskTemplate.description ??
                                                    '—'}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {taskTemplate.taskCount} task
                                            {taskTemplate.taskCount === 1
                                                ? ''
                                                : 's'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {taskTemplate.createdAt}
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
                                                            {`Open actions for ${taskTemplate.name}`}
                                                        </span>
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <Link
                                                        href={show.url({
                                                            organization:
                                                                organization.slug,
                                                            taskTemplate:
                                                                taskTemplate.id,
                                                        })}
                                                    >
                                                        <DropdownMenuItem>
                                                            <Eye />
                                                            View template
                                                        </DropdownMenuItem>
                                                    </Link>
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            void openEdit(
                                                                taskTemplate,
                                                            )
                                                        }
                                                        disabled={
                                                            loadingEditId ===
                                                            taskTemplate.id
                                                        }
                                                    >
                                                        {loadingEditId ===
                                                        taskTemplate.id ? (
                                                            <Spinner />
                                                        ) : (
                                                            <Pencil />
                                                        )}
                                                        Edit template
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            setDeleting(
                                                                taskTemplate,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        Delete template
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <PaginationFooter
                            paginator={taskTemplates}
                            only={['taskTemplates']}
                        />
                    </>
                )}

                {editing && (
                    <EditTaskTemplateDialog
                        key={editing.taskTemplate.id}
                        open
                        onOpenChange={(open) => {
                            if (!open) {
                                setEditing(null);
                            }
                        }}
                        organization={organization}
                        taskTemplate={editing.taskTemplate}
                        tasks={editing.tasks}
                    />
                )}

                {deleting && (
                    <DeleteTaskTemplateDialog
                        key={deleting.id}
                        open
                        onOpenChange={(open) => {
                            if (!open) {
                                setDeleting(null);
                            }
                        }}
                        organization={organization}
                        taskTemplate={deleting}
                    />
                )}
            </CardContent>
        </Card>
    );
}
