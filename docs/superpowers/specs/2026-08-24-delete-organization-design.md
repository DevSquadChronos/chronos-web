# Delete Organization — Design

## Problem

There is no way to permanently delete an organization today. `OrganizationPolicy::delete()` and the `DeleteOrganization` permission already exist (granted to the `Owner` role only via `DefaultOrganizationRoles::definitions()`), but nothing calls them — no route, controller, or UI.

## Scope

- Owner-only, immediate and permanent deletion (no soft-delete, no grace period).
- Confirmation requires typing the organization's exact name (GitHub-style), not a password.
- After deletion, every affected member (not just the one who deleted) whose `current_organization_id` pointed at the deleted org is reassigned to another org they belong to, if they have one; otherwise it's left `null` and they land on onboarding on next visit.

Out of scope: soft delete / recovery window, billing/subscription implications (none exist in this app), notifying members by email.

## Existing pieces this relies on

- `OrganizationPolicy::delete(User, Organization)` — already checks `OrganizationPermission::DeleteOrganization`.
- `DefaultOrganizationRoles::definitions()` — only `Owner` has `DeleteOrganization` (via `OrganizationPermission::cases()`), so no authorization change is needed.
- DB cascade behavior already in place:
  - `organization_user.organization_id` → `cascadeOnDelete()`
  - `organization_invitations.organization_id` → `cascadeOnDelete()`
  - `organization_user_permission_overrides.organization_id` → `cascadeOnDelete()`
  - `users.current_organization_id` → `nullOnDelete()`
- `TenancyServiceProvider` already wires `Events\TenantDeleted` → `Jobs\DeleteDatabase`, `shouldBeQueued(false)` (synchronous, same as tenant creation). Deleting the `Organization` model row drops the tenant database automatically — no new plumbing needed for that.
- `HandleInertiaRequests::share()` already derives `can.organization.deleteOrganization` from `OrganizationPermission::cases()`, so the frontend gate needs no new shared prop.

## Backend

### Route

Add to the existing `settings/organization` group in `routes/tenant.php`:

```php
Route::delete('/', [OrganizationController::class, 'destroy'])->name('destroy');
```

### Request

New `App\Http\Requests\Settings\OrganizationDeleteRequest`:
- `authorize()`: `$this->user()->can('delete', tenant())`
- `rules()`: `name` is `required|string`, plus a closure rule asserting it exactly matches `tenant()->name` (mismatch → validation error on `name`, same UX as any other form error).

### Controller

`OrganizationController::destroy(OrganizationDeleteRequest $request)`:

1. Resolve `$organization = tenant()`.
2. Before deleting, compute reassignment targets:
   ```php
   $affectedUsers = $organization->users()->get();

   $reassignments = $affectedUsers->mapWithKeys(function (User $user) use ($organization) {
       $nextOrganization = $user->organizations()
           ->where('organizations.id', '!=', $organization->id)
           ->oldest('organizations.created_at')
           ->first();

       return [$user->id => $nextOrganization?->id];
   });
   ```
   (Only users whose `current_organization_id === $organization->id` need updating, but computing it for all members and filtering is simpler and cheap — member lists are small.)
3. `$organization->delete()` — cascades pivot/invitation/override rows, drops the tenant database via the existing `TenantDeleted` event.
4. For each user in `$reassignments` whose `current_organization_id` was this org (re-check post-delete, since the FK already nulled it) and who has a non-null target, update `current_organization_id` to that target. Skip users whose target is null — the FK's `nullOnDelete()` already left them `null`.
5. Flash a success toast: `__('Organization deleted.')`.
6. Redirect: reload the acting user (`$request->user()->refresh()`); if `current_organization_id` is set, `to_route('dashboard.index', ['organization' => $request->user()->currentOrganization->slug])`; otherwise `to_route('onboarding.organization.create')`.

### Why compute reassignment before deleting

`$organization->users()` (the `BelongsToMany`) stops returning rows once the pivot rows cascade-delete, so the member list and their other-organization membership must be captured before step 3.

## Frontend

### `resources/js/pages/settings/organization.tsx`

Add a "Danger Zone" section below the existing card, rendered only when `can.organization.deleteOrganization` is true (read via `usePage().props.can`, same shared prop already used by the sidebar). Extract it into a new component `resources/js/components/settings/delete-organization.tsx`, mirroring `resources/js/components/delete-user.tsx`:

- Same red warning box copy pattern ("Please proceed with caution, this cannot be undone.").
- `Dialog` (not `AlertDialog`, to match `delete-user.tsx`'s existing pattern for destructive+form actions) containing:
  - Explanation text naming the organization and warning that all its projects, tasks, members, and tracked data are permanently deleted.
  - A text `Input` bound to local state, labeled "Type **{organization.name}** to confirm".
  - Submit button (`variant="destructive"`, `disabled={value !== organization.name || processing}`), wired to `OrganizationController.destroy.form({ organization: organization.slug })` via Inertia's `<Form>`.
- On success, Inertia's redirect (server-driven, per the controller above) takes over — no client-side redirect needed.

## Testing

New `tests/Feature/DeleteOrganizationTest.php`:

- Owner can delete; organization row, tenant database, pivot rows, and invitations are gone afterward.
- Admin/Manager/Member get 403 (policy already enforces this — test guards the wiring, not the policy itself).
- Wrong confirmation name → validation error, organization untouched.
- A deleted member who belongs to another organization is reassigned to it (`current_organization_id` updated).
- A deleted member who belongs to no other organization ends up with `current_organization_id === null` and is redirected to onboarding on next visit (reuses the existing "removed from organization" pattern from `DashboardTest.php`).
- The acting Owner, if they belong to another organization, is redirected straight to that organization's dashboard; if not, to onboarding.

No new migrations. No changes to `OrganizationPolicy` or `DefaultOrganizationRoles` — both already support this.
