# Edit Task Template Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a user with the `Manage projects` permission edit an existing task template's name, description, and full task list, without affecting any previously created work.

**Architecture:** Follow the existing `store`/`show` pattern in `TaskTemplatesController` exactly. Add an `update` action (PUT) backed by a new `UpdateRequest` and `UpdateTaskTemplate` action class that replaces the template's `TaskTemplateTask` rows wholesale inside a transaction. Add a JSON-returning `edit` action (GET) so the edit dialog can be opened directly from the templates table without a full page navigation — the show page already has the data loaded and doesn't need it. The frontend edit dialog mirrors `create-task-template-dialog.tsx`'s local-state pattern (not Inertia's `<Form>`, because it needs dynamic add/remove task rows).

**Tech Stack:** Laravel 13 (PHP 8.5), Inertia v3 + React 19, Pest 4, Laravel Wayfinder.

**Design doc:** `docs/superpowers/specs/2026-08-20-edit-task-template-design.md`

## Global Constraints

- `declare(strict_types = 1);` at the top of every new/modified PHP file (matches existing files).
- Explicit return types and parameter type hints on all PHP methods.
- Curly braces for all control structures, even single-line bodies.
- No comments explaining *what* code does; PHPDoc only where the existing files already use it (array shapes).
- Run `vendor/bin/pint --dirty --format agent` after any PHP changes, before committing.
- Run `php artisan test --compact --filter=TaskTemplatesControllerTest` after backend changes to confirm nothing regressed.
- Frontend: no new dependencies; reuse existing UI primitives (`@/components/ui/*`) and icons from `lucide-react` already used elsewhere in this file set.
- Editing a template must never touch real `Task` records — there is currently no feature that copies `TaskTemplateTask` rows into `Task` rows, so this holds by construction; tests assert `Task::count()` is unaffected as a guardrail.
- Deletion and its confirmation step are explicitly out of scope for this plan.

---

## Task 1: Backend — `update` endpoint (route, policy, request, action, controller)

**Files:**
- Modify: `routes/tenant.php:54-58` (task-templates route group)
- Modify: `app/Policies/TaskTemplatePolicy.php`
- Create: `app/Http/Requests/TaskTemplates/UpdateRequest.php`
- Create: `app/Actions/TaskTemplates/UpdateTaskTemplate.php`
- Modify: `app/Http/Controllers/TaskTemplatesController.php`
- Test: `tests/Feature/TaskTemplatesControllerTest.php`

**Interfaces:**
- Produces: route `task-templates.update` (`PUT /{organization}/task-templates/{taskTemplate}`); `TaskTemplatePolicy::update(User $user, TaskTemplate $taskTemplate): bool`; `UpdateRequest::rules()` / `UpdateRequest::authorize()`; `UpdateTaskTemplate::handle(TaskTemplate $taskTemplate, array $data): TaskTemplate`; `TaskTemplatesController::update(UpdateRequest $request, TaskTemplate $taskTemplate, UpdateTaskTemplate $updateTaskTemplate): RedirectResponse`.

- [ ] **Step 1: Write the failing feature tests**

Append to `tests/Feature/TaskTemplatesControllerTest.php` (after the last existing test in the file):

```php
test('a task template name, description and tasks can be updated', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create([
            'name'        => 'Bug Triage',
            'description' => 'Old description',
        ]);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Old task',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'        => 'Bug Triage v2',
            'description' => 'New description',
            'tasks'       => [
                ['title' => 'Review new reports', 'description' => 'Check the backlog'],
                ['title' => 'Prioritize'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($taskTemplate) {
        $taskTemplate = TaskTemplate::query()->findOrFail($taskTemplate->id);

        $taskTemplateTasks = TaskTemplateTask::query()
            ->where('task_template_id', $taskTemplate->id)
            ->orderBy('id')
            ->get();

        expect($taskTemplate->name)->toBe('Bug Triage v2')
            ->and($taskTemplate->description)->toBe('New description')
            ->and($taskTemplateTasks)->toHaveCount(2)
            ->and($taskTemplateTasks[0]->title)->toBe('Review new reports')
            ->and($taskTemplateTasks[0]->description)->toBe('Check the backlog')
            ->and($taskTemplateTasks[1]->title)->toBe('Prioritize')
            ->and($taskTemplateTasks[1]->description)->toBeNull();
    });
});

test('a user without ManageProjects cannot update a task template', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($viewer)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Sneaky Rename',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertForbidden();

    expect($organization->run(fn() => TaskTemplate::query()->findOrFail($taskTemplate->id))->name)->toBe('Bug Triage');
});

test('an updated task template requires at least one task', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [],
        ])
        ->assertSessionHasErrors('tasks');
});

test('an updated task template name must be unique, ignoring itself', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        TaskTemplate::factory()->create(['name' => 'Onboarding Checklist']);

        return TaskTemplate::factory()->create(['name' => 'Bug Triage']);
    });

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Onboarding Checklist',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasErrors('name');
});

test('updating a task template does not create or modify any real tasks', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create(['name' => 'Bug Triage']));

    actingAs($owner)
        ->put(route('task-templates.update', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]), [
            'name'  => 'Bug Triage',
            'tasks' => [['title' => 'Review new reports']],
        ])
        ->assertSessionHasNoErrors();

    $organization->run(function () {
        expect(Task::query()->count())->toBe(0);
    });
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=TaskTemplatesControllerTest`
Expected: FAIL — `Route [task-templates.update] not defined.`

- [ ] **Step 3: Add the route**

In `routes/tenant.php`, replace the `task-templates` group (lines 54-58):

```php
Route::prefix('task-templates')->as('task-templates.')->group(function () {
    Route::get('/', [TaskTemplatesController::class, 'index'])->name('index');
    Route::get('/{taskTemplate}', [TaskTemplatesController::class, 'show'])->name('show');
    Route::post('/', [TaskTemplatesController::class, 'store'])->name('store');
    Route::put('/{taskTemplate}', [TaskTemplatesController::class, 'update'])->name('update');
});
```

- [ ] **Step 4: Add the policy method**

In `app/Policies/TaskTemplatePolicy.php`, add after `create()`:

```php
    public function update(User $user, TaskTemplate $taskTemplate): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ManageProjects);
    }
```

- [ ] **Step 5: Create the form request**

Create `app/Http/Requests/TaskTemplates/UpdateRequest.php`:

```php
<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

use App\Models\TaskTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->taskTemplate());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255', Rule::unique('task_templates', 'name')->ignore($this->taskTemplate())],
            'description'         => ['nullable', 'string', 'max:1000'],
            'tasks'               => ['required', 'array', 'min:1'],
            'tasks.*.title'       => ['required', 'string', 'max:255'],
            'tasks.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function taskTemplate(): TaskTemplate
    {
        /** @var TaskTemplate $taskTemplate */
        $taskTemplate = $this->route('taskTemplate');

        return $taskTemplate;
    }
}
```

- [ ] **Step 6: Create the action class**

Create `app/Actions/TaskTemplates/UpdateTaskTemplate.php`:

```php
<?php

declare(strict_types = 1);

namespace App\Actions\TaskTemplates;

use App\Models\TaskTemplate;
use Illuminate\Support\Facades\DB;

class UpdateTaskTemplate
{
    /** @param array<string, mixed> $data */
    public function handle(TaskTemplate $taskTemplate, array $data): TaskTemplate
    {
        return DB::transaction(function () use ($taskTemplate, $data) {
            $taskTemplate->update([
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $taskTemplate->taskTemplateTasks()->delete();

            $taskTemplate->taskTemplateTasks()->createMany(
                collect((array) $data['tasks'])->map(fn(array $task) => [
                    'title'       => $task['title'],
                    'description' => $task['description'] ?? null,
                ])->all()
            );

            return $taskTemplate;
        });
    }
}
```

- [ ] **Step 7: Add the controller action**

In `app/Http/Controllers/TaskTemplatesController.php`, add the `use` import `use App\Actions\TaskTemplates\UpdateTaskTemplate;` and `use App\Http\Requests\TaskTemplates\UpdateRequest;`, then add after `store()`:

```php
    public function update(UpdateRequest $request, TaskTemplate $taskTemplate, UpdateTaskTemplate $updateTaskTemplate): RedirectResponse
    {
        $updateTaskTemplate->handle($taskTemplate, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task template updated.')]);

        return back();
    }
```

- [ ] **Step 8: Run tests to verify they pass**

Run: `php artisan test --compact --filter=TaskTemplatesControllerTest`
Expected: PASS (all tests in the file, including the 5 new ones)

- [ ] **Step 9: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add routes/tenant.php app/Policies/TaskTemplatePolicy.php app/Http/Requests/TaskTemplates/UpdateRequest.php app/Actions/TaskTemplates/UpdateTaskTemplate.php app/Http/Controllers/TaskTemplatesController.php tests/Feature/TaskTemplatesControllerTest.php
git commit -m "DTT-68: Add update endpoint for task templates"
```

---

## Task 2: Backend — `edit` JSON endpoint

**Files:**
- Modify: `routes/tenant.php`
- Modify: `app/Http/Controllers/TaskTemplatesController.php`
- Test: `tests/Feature/TaskTemplatesControllerTest.php`

**Interfaces:**
- Consumes: `TaskTemplateResource`, `TaskTemplateTaskResource::forTask()` (already used by `show()`).
- Produces: route `task-templates.edit` (`GET /{organization}/task-templates/{taskTemplate}/edit`), JSON shape `{ taskTemplate: {...}, tasks: [...] }` — same shape as the `show` Inertia page's props, used by the frontend edit dialog when opened from the table.

- [ ] **Step 1: Write the failing feature tests**

Append to `tests/Feature/TaskTemplatesControllerTest.php`:

```php
test('a user with ManageProjects can fetch edit data for a task template', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(function () {
        $taskTemplate = TaskTemplate::factory()->create(['name' => 'Bug Triage']);

        TaskTemplateTask::factory()->create([
            'task_template_id' => $taskTemplate->id,
            'title'            => 'Review new reports',
        ]);

        return $taskTemplate;
    });

    actingAs($owner)
        ->getJson(route('task-templates.edit', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertOk()
        ->assertJsonPath('taskTemplate.name', 'Bug Triage')
        ->assertJsonPath('tasks.0.title', 'Review new reports');
});

test('a user without ManageProjects cannot fetch edit data for a task template', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $taskTemplate = $organization->run(fn() => TaskTemplate::factory()->create());

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($viewer)
        ->getJson(route('task-templates.edit', ['organization' => $organization->slug, 'taskTemplate' => $taskTemplate->id]))
        ->assertForbidden();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=TaskTemplatesControllerTest`
Expected: FAIL — `Route [task-templates.edit] not defined.`

- [ ] **Step 3: Add the route**

In `routes/tenant.php`, add to the `task-templates` group, before the `update` line:

```php
    Route::get('/{taskTemplate}/edit', [TaskTemplatesController::class, 'edit'])->name('edit');
```

- [ ] **Step 4: Add the controller action**

In `app/Http/Controllers/TaskTemplatesController.php`, add the import `use Illuminate\Http\JsonResponse;`, then add after `show()`:

```php
    public function edit(TaskTemplate $taskTemplate): JsonResponse
    {
        $this->authorize('update', $taskTemplate);

        return response()->json([
            'taskTemplate' => new TaskTemplateResource($taskTemplate)->resolve(),
            'tasks'        => $taskTemplate->taskTemplateTasks()
                ->orderBy('id')
                ->get()
                ->map(fn(TaskTemplateTask $task) => TaskTemplateTaskResource::forTask($task)),
        ]);
    }
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact --filter=TaskTemplatesControllerTest`
Expected: PASS (all tests in the file)

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add routes/tenant.php app/Http/Controllers/TaskTemplatesController.php tests/Feature/TaskTemplatesControllerTest.php
git commit -m "DTT-68: Add JSON edit endpoint for task templates"
```

---

## Task 3: Regenerate Wayfinder routes + edit dialog component

**Files:**
- Modify (generated): `resources/js/routes/task-templates/index.ts`
- Create: `resources/js/components/task-templates/edit-task-template-dialog.tsx`

**Interfaces:**
- Consumes: `edit`/`update` functions exported from `@/routes/task-templates` (generated in this task); `TaskTemplate`/`TaskTemplateTask` types from `@/types/task-templates`.
- Produces: `EditTaskTemplateDialog` component with props `{ open: boolean; onOpenChange: (open: boolean) => void; organization: { slug: string }; taskTemplate: TaskTemplate; tasks: TaskTemplateTask[] }`, consumed by Tasks 4 and 5.

- [ ] **Step 1: Regenerate Wayfinder routes**

Run: `php artisan wayfinder:generate`

Expected: `resources/js/routes/task-templates/index.ts` now also exports `edit` and `update` functions (with `.url()`, `.get()`/`.put()`, `.form` helpers), matching the shape of the existing `index`/`show`/`store` exports in that file, and the `taskTemplates` default export object includes `edit` and `update` keys.

- [ ] **Step 2: Verify the generated file**

Run: `grep -n "export const edit\|export const update" resources/js/routes/task-templates/index.ts`
Expected: both lines found.

- [ ] **Step 3: Create the edit dialog component**

Create `resources/js/components/task-templates/edit-task-template-dialog.tsx`:

```tsx
import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/task-templates';
import type { TaskTemplate, TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly taskTemplate: TaskTemplate;
    readonly tasks: TaskTemplateTask[];
};

type TaskRow = {
    title: string;
    description: string;
};

type Errors = Record<string, string>;

type SubmittedTask = {
    task: TaskRow;
    originalIndex: number;
};

function remapTaskErrors(
    formErrors: Errors,
    submittedTasks: SubmittedTask[],
): Errors {
    const remapped: Errors = {};

    for (const [key, message] of Object.entries(formErrors)) {
        const match = /^tasks\.(\d+)\.(.+)$/.exec(key);
        const originalIndex = match
            ? submittedTasks[Number(match[1])]?.originalIndex
            : undefined;

        remapped[
            match && originalIndex !== undefined
                ? `tasks.${originalIndex}.${match[2]}`
                : key
        ] = message;
    }

    return remapped;
}

function toTaskRows(tasks: TaskTemplateTask[]): TaskRow[] {
    return tasks.length > 0
        ? tasks.map((task) => ({
              title: task.title,
              description: task.description ?? '',
          }))
        : [{ title: '', description: '' }];
}

export default function EditTaskTemplateDialog({
    open,
    onOpenChange,
    organization,
    taskTemplate,
    tasks,
}: Props) {
    const [name, setName] = useState(taskTemplate.name);
    const [description, setDescription] = useState(
        taskTemplate.description ?? '',
    );
    const [taskRows, setTaskRows] = useState<TaskRow[]>(toTaskRows(tasks));
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && processing) {
            return;
        }

        onOpenChange(nextOpen);
    }

    function updateTask(index: number, field: keyof TaskRow, value: string) {
        setTaskRows((current) =>
            current.map((task, taskIndex) =>
                taskIndex === index ? { ...task, [field]: value } : task,
            ),
        );
    }

    function addTask() {
        setTaskRows((current) => [
            ...current,
            { title: '', description: '' },
        ]);
    }

    function removeTask(index: number) {
        setTaskRows((current) =>
            current.filter((_, taskIndex) => taskIndex !== index),
        );
    }

    const hasValidTask = taskRows.some((task) => task.title.trim() !== '');
    const canSubmit = name.trim() !== '' && hasValidTask && !processing;

    function submit() {
        setProcessing(true);
        setErrors({});

        const submittedTasks: SubmittedTask[] = taskRows
            .map((task, originalIndex) => ({ task, originalIndex }))
            .filter(({ task }) => task.title.trim() !== '');

        router.put(
            update.url({
                organization: organization.slug,
                taskTemplate: taskTemplate.id,
            }),
            {
                name,
                description: description || null,
                tasks: submittedTasks.map(({ task }) => ({
                    title: task.title,
                    description: task.description || null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onError: (formErrors) =>
                    setErrors(
                        remapTaskErrors(formErrors as Errors, submittedTasks),
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit task template</DialogTitle>
                    <DialogDescription>
                        Changes only apply to future use of this template.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-name">
                            Template name
                        </Label>
                        <Input
                            id="edit-task-template-name"
                            type="text"
                            required
                            autoFocus
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            aria-invalid={Boolean(errors.name)}
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-description">
                            Description
                            <span className="font-normal text-muted-foreground">
                                Optional
                            </span>
                        </Label>
                        <Textarea
                            id="edit-task-template-description"
                            rows={3}
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            className="h-28 resize-none"
                            aria-invalid={Boolean(errors.description)}
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="border-t pt-3">
                        <Label>Tasks</Label>
                    </div>

                    <div className="grid max-h-80 gap-3 overflow-y-auto">
                        {taskRows.map((task, index) => (
                            <div
                                key={index}
                                className="grid gap-2 rounded-lg border p-3"
                            >
                                <div className="flex items-center gap-2">
                                    <Input
                                        type="text"
                                        value={task.title}
                                        onChange={(event) =>
                                            updateTask(
                                                index,
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Task title"
                                        aria-invalid={Boolean(
                                            errors[`tasks.${index}.title`],
                                        )}
                                        className="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => removeTask(index)}
                                        disabled={taskRows.length === 1}
                                    >
                                        <X />
                                        <span className="sr-only">
                                            Remove task
                                        </span>
                                    </Button>
                                </div>
                                <Textarea
                                    rows={2}
                                    value={task.description}
                                    onChange={(event) =>
                                        updateTask(
                                            index,
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    className="h-18 resize-none"
                                    placeholder="Task description (optional)"
                                />
                                <InputError
                                    message={errors[`tasks.${index}.title`]}
                                />
                                <InputError
                                    message={
                                        errors[`tasks.${index}.description`]
                                    }
                                />
                            </div>
                        ))}

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addTask}
                        >
                            <Plus />
                            Add task
                        </Button>
                        <InputError message={errors.tasks} />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={() => handleOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        disabled={!canSubmit}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        Save changes
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
```

- [ ] **Step 4: Type-check**

Run: `pnpm run build` (or the project's configured `tsc --noEmit`/lint script if faster — check `package.json` scripts)
Expected: no new TypeScript errors from `edit-task-template-dialog.tsx`.

- [ ] **Step 5: Commit**

```bash
git add resources/js/routes/task-templates/index.ts resources/js/components/task-templates/edit-task-template-dialog.tsx
git commit -m "DTT-68: Add edit task template dialog component"
```

---

## Task 4: Wire edit into the templates table

**Files:**
- Modify: `resources/js/components/task-templates/task-templates-table.tsx`

**Interfaces:**
- Consumes: `EditTaskTemplateDialog` (Task 3); `edit` route function from `@/routes/task-templates`; existing `TaskTemplate`/`TaskTemplateTask` types.

- [ ] **Step 1: Add imports and state**

In `resources/js/components/task-templates/task-templates-table.tsx`, update the imports and add local state. Replace the top of the file (imports through the `Props` type, lines 1-35) with:

```tsx
import { Link } from '@inertiajs/react';
import { Eye, MoreHorizontal, Pencil } from 'lucide-react';
import { useState } from 'react';
import EditTaskTemplateDialog from '@/components/task-templates/edit-task-template-dialog';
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
```

- [ ] **Step 2: Add state and the fetch handler inside the component**

In the same file, inside `export default function TaskTemplatesTable(...)`, right after the existing `useDebouncedValue` call, add:

```tsx
    const [editing, setEditing] = useState<EditingTaskTemplate | null>(null);
    const [loadingEditId, setLoadingEditId] = useState<number | null>(null);

    async function openEdit(taskTemplate: TaskTemplate) {
        setLoadingEditId(taskTemplate.id);

        const response = await fetch(
            edit.url({
                organization: organization.slug,
                taskTemplate: taskTemplate.id,
            }),
            { headers: { Accept: 'application/json' } },
        );
        const data = (await response.json()) as EditingTaskTemplate;

        setEditing(data);
        setLoadingEditId(null);
    }
```

- [ ] **Step 3: Add the dropdown menu item**

In the same file, inside `<DropdownMenuContent align="end">`, after the existing `<Link>`-wrapped "View template" item, add:

```tsx
                                                    <DropdownMenuItem
                                                        onSelect={(event) => {
                                                            event.preventDefault();
                                                            void openEdit(
                                                                taskTemplate,
                                                            );
                                                        }}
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
```

- [ ] **Step 4: Render the dialog**

At the end of the component, just before the final closing `</Card>`, add:

```tsx
                {editing && (
                    <EditTaskTemplateDialog
                        key={editing.taskTemplate.id}
                        open={editing !== null}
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
```

- [ ] **Step 5: Type-check**

Run: `pnpm run build`
Expected: no new TypeScript errors.

- [ ] **Step 6: Manual verification**

Start the dev server (`composer run dev` or as the project normally runs it), open the Task Templates page, click the row actions menu, click "Edit template", confirm the dialog opens pre-filled with the template's current name/description/tasks, edit a value, save, and confirm the table row and toast reflect the change. If you can't run the dev server in this environment, state that explicitly rather than claiming this was verified.

- [ ] **Step 7: Commit**

```bash
git add resources/js/components/task-templates/task-templates-table.tsx
git commit -m "DTT-68: Add edit action to task templates table"
```

---

## Task 5: Wire edit into the show page

**Files:**
- Modify: `resources/js/pages/task-templates/show.tsx`

**Interfaces:**
- Consumes: `EditTaskTemplateDialog` (Task 3); the page's existing `taskTemplate`/`tasks` props (already fully loaded — no fetch needed here).

- [ ] **Step 1: Add state and the edit button**

Replace the full contents of `resources/js/pages/task-templates/show.tsx` with:

```tsx
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, SquareCheckBig } from 'lucide-react';
import { useState } from 'react';
import EditTaskTemplateDialog from '@/components/task-templates/edit-task-template-dialog';
import TaskTemplateTasksList from '@/components/task-templates/task-template-tasks-list';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as taskTemplatesIndex } from '@/routes/task-templates';
import type { Organization } from '@/types';
import type { TaskTemplate, TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly taskTemplate: TaskTemplate;
    readonly tasks: TaskTemplateTask[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TaskTemplateShow({ taskTemplate, tasks }: Props) {
    const [editOpen, setEditOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    return (
        <>
            <Head title={taskTemplate.name} />

            {currentOrganization && (
                <Link
                    href={taskTemplatesIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to task templates
                </Link>
            )}

            <div className="flex items-start justify-between">
                <div>
                    <h1 className="text-2xl font-bold">{taskTemplate.name}</h1>
                    <p className="mt-0.5 text-muted-foreground">
                        {taskTemplate.description ?? 'No description.'}
                    </p>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {taskTemplate.createdAt}
                    </p>
                </div>

                <Button variant="outline" onClick={() => setEditOpen(true)}>
                    <Pencil />
                    Edit
                </Button>
            </div>

            <Card>
                <CardHeader className="flex items-center gap-2">
                    <CardTitle className="flex items-center gap-2">
                        <SquareCheckBig className="size-4" />
                        Tasks
                    </CardTitle>
                </CardHeader>

                <CardContent>
                    <TaskTemplateTasksList tasks={tasks} />
                </CardContent>
            </Card>

            {currentOrganization && (
                <EditTaskTemplateDialog
                    key={taskTemplate.id}
                    open={editOpen}
                    onOpenChange={setEditOpen}
                    organization={{ slug: currentOrganization.slug }}
                    taskTemplate={taskTemplate}
                    tasks={tasks}
                />
            )}
        </>
    );
}
```

- [ ] **Step 2: Type-check**

Run: `pnpm run build`
Expected: no new TypeScript errors.

- [ ] **Step 3: Manual verification**

Open a task template's show page, click "Edit", confirm the dialog opens pre-filled with the already-loaded data (no network request), edit a value, save, and confirm the page reflects the change. If you can't run the dev server in this environment, state that explicitly rather than claiming this was verified.

- [ ] **Step 4: Commit**

```bash
git add resources/js/pages/task-templates/show.tsx
git commit -m "DTT-68: Add edit action to task template show page"
```

---

## Final check

- [ ] Run the full backend test suite for this area once more: `php artisan test --compact --filter=TaskTemplatesControllerTest`
- [ ] Run `vendor/bin/pint --format agent` (no `--dirty`, to catch anything missed) and commit any formatting fixes separately if needed.
- [ ] Confirm `git log` shows one commit per task, and `git status` is clean.
