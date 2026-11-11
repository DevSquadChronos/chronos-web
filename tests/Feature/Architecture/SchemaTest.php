<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\Schema;

/**
 * Tables holding organization data directly. Children reached only through
 * their parent (role_permissions, task_template_tasks, tracking_session_periods,
 * usb_volume_files) are isolated by the parent's foreign key.
 */
const ORGANIZATION_TABLES = [
    'roles',
    'organization_user',
    'organization_invitations',
    'organization_allowed_domains',
    'projects',
    'project_user',
    'tasks',
    'task_templates',
    'alerts',
    'jira_connections',
    'jira_projects',
    'jira_tasks',
    'time_doctor_connections',
    'time_doctor_imports',
    'time_doctor_import_items',
    'time_doctor_import_windows',
    'organization_api_keys',
    'monitoring_settings',
    'time_entries',
    'time_entry_adjustments',
    'tracking_sessions',
    'screenshots',
    'activities',
    'usb_device_events',
    'git_remote_events',
];

test('there is a single migrations folder', function (): void {
    expect(database_path('migrations/tenant'))->not->toBeDirectory();
});

test('every table is defined by one create migration, with no alter migrations left', function (): void {
    $migrations = collect(glob(database_path('migrations/*.php')))->map(fn(string $path) => basename($path, '.php'));

    expect($migrations->reject(fn(string $name) => str_contains($name, '_create_'))->values()->all())->toBeEmpty();
});

test('every organization table references its organization with a cascading foreign key', function (string $table): void {
    $foreignKey = collect(Schema::getForeignKeys($table))
        ->first(fn(array $key) => $key['columns'] === ['organization_id']);

    expect($foreignKey)->not->toBeNull()
        ->and($foreignKey['foreign_table'])->toBe('organizations')
        ->and($foreignKey['foreign_columns'])->toBe(['id'])
        ->and(mb_strtolower($foreignKey['on_delete']))->toBe('cascade');
})->with(ORGANIZATION_TABLES);

test('a membership references its role through a foreign key', function (): void {
    $foreignKey = collect(Schema::getForeignKeys('organization_user'))
        ->first(fn(array $key) => $key['columns'] === ['role_id']);

    expect($foreignKey)->not->toBeNull()
        ->and($foreignKey['foreign_table'])->toBe('roles')
        ->and(Schema::hasColumn('organization_user', 'role'))->toBeFalse();
});
