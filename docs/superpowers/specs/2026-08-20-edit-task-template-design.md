# Edit Task Template — Design

**Related work:** Task template edit/delete (this design covers edit only; delete is a follow-up)
**Date:** 2026-08-20

## Goal

Allow a user with the `Manage projects` permission to edit an existing task template's name, description, and task list. Deletion is explicitly out of scope for this pass and will be a separate follow-up (with a confirmation step, per the original acceptance criteria).

## Scope

Editing covers:
- Template `name` and `description`.
- The full task list: add, remove, and edit `TaskTemplateTask` rows (title/description).

## Backend

### Routes (`routes/tenant.php`)

Add alongside the existing `task-templates.` group:
- `PUT /task-templates/{taskTemplate}` → `TaskTemplatesController::update`, named `task-templates.update`.
- `GET /task-templates/{taskTemplate}/edit` → `TaskTemplatesController::edit`, named `task-templates.edit`. Returns a plain JSON payload (not an Inertia page) so the edit dialog can be opened directly from the templates table without a full page navigation.

### Controller

`TaskTemplatesController`:
- `edit(TaskTemplate $taskTemplate)`: authorizes via policy, returns `response()->json(['template' => TaskTemplateResource, 'tasks' => TaskTemplateTaskResource::collection(...)])`, reusing the same resources as `show`.
- `update(UpdateRequest $request, TaskTemplate $taskTemplate)`: delegates to `UpdateTaskTemplate::handle()`, redirects back (Inertia) with a success flash.

### Form Request

`App\Http\Requests\TaskTemplates\UpdateRequest`, mirroring `StoreRequest`:
- `authorize()`: `$this->user()->can('update', $this->route('taskTemplate'))`.
- `name`: required, string, unique on `task_templates.name` scoped to the tenant, ignoring the current record's id.
- `description`: nullable, string.
- `tasks`: required array, min:1.
- `tasks.*.title`: required, string.
- `tasks.*.description`: nullable, string.

### Action

`App\Actions\TaskTemplates\UpdateTaskTemplate`, mirroring `CreateTaskTemplate`:
- Wrapped in `DB::transaction`.
- Updates the template's `name` and `description`.
- Deletes all existing `taskTemplateTasks` for the template and bulk `createMany`s the submitted list.
- This is a full replace, not a diff-by-id merge — the frontend form (like the create form) doesn't track task-row identity across edits, and no other feature reads `TaskTemplateTask` ids, so replace-in-place is simplest and matches the existing create-time bulk-insert style.

### Policy

`TaskTemplatePolicy::update($user, TaskTemplate $taskTemplate)`: same `OrganizationPermission::ManageProjects` check used by `viewAny`/`view`/`create`.

## Frontend

### `edit-task-template-dialog.tsx` (new)

`resources/js/components/task-templates/edit-task-template-dialog.tsx`, structurally mirroring `create-task-template-dialog.tsx`:
- Local `useState` for `name`, `description`, `tasks[]`, `processing`, `errors` — pre-filled from props passed in when the dialog opens.
- Same add/remove-row behavior and empty-title-row filtering/`remapTaskErrors` logic as the create dialog.
- Submits via `router.put` to the Wayfinder-generated `update` action instead of `router.post`.

### Entry points

1. **Templates table** (`task-templates-table.tsx`): add an "Edit template" dropdown item next to "View template". On click: `fetch` the new `task-templates.edit` JSON endpoint for that row, then open the dialog pre-filled with the response. Show a brief loading state on the menu item while the fetch is in flight.
2. **Show page** (`pages/task-templates/show.tsx`): add an "Edit" button. `taskTemplate` and `tasks` are already loaded as page props, so the dialog opens directly with no fetch.

### After save

On successful `update`, reload the current page's data (`router.reload`) so the updated name/description/task count is reflected immediately — the index table's `taskCount` and the show page's task list.

## Acceptance criteria mapping

- **"Editing a template does not retroactively change tasks already created from it"** — already true by construction: there is currently no "apply template to a project" feature in this codebase. `TaskTemplateTask` rows are never copied into real `Task` records, so there is no existing coupling that editing could break. No additional code is needed to satisfy this; noted here for traceability.
- **"Deleting a template does not affect tasks already created from it"** — not applicable to this pass; deletion is a follow-up.
- **"A confirmation step is shown before deletion"** — not applicable to this pass.

## Testing

Feature tests (Pest) for:
- `TaskTemplatesController::update`: happy path updates name/description and replaces the task list (old task rows gone, new ones present).
- Authorization: a user without `Manage projects` cannot update (403).
- Validation: duplicate name (excluding self), missing tasks, empty title per task.
- `edit` endpoint: returns template + tasks JSON, authorization-gated the same as `update`.

## Out of scope

- Delete flow and its confirmation step (separate follow-up).
- Any "apply template to project" feature — doesn't exist yet and isn't needed for this AC to hold.
