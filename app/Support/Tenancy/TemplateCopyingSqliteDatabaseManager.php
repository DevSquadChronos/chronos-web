<?php

declare(strict_types = 1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;

class TemplateCopyingSqliteDatabaseManager extends SQLiteDatabaseManager
{
    #[\Override]
    public function createDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            $template = $this->buildTemplateOnce();

            return copy($template, $this->path($tenant->database()->getName()));
        } catch (\Throwable) {
            return false;
        }
    }

    #[\Override]
    public function deleteDatabase(TenantWithDatabase $tenant): bool
    {
        try {
            return unlink($this->path($tenant->database()->getName()));
        } catch (\Throwable) {
            return false;
        }
    }

    #[\Override]
    public function databaseExists(string $name): bool
    {
        return file_exists($this->path($name));
    }

    /**
     * @param  array<string, mixed>  $baseConfig
     * @return array<string, mixed>
     */
    #[\Override]
    public function makeConnectionConfig(array $baseConfig, string $databaseName): array
    {
        $baseConfig['database'] = $this->path($databaseName);

        return $baseConfig;
    }

    public static function directory(): string
    {
        $token = ParallelTesting::token();

        return $token
            ? storage_path("framework/testing/tenants/{$token}")
            : storage_path('framework/testing/tenants/serial');
    }

    private function path(string $databaseName): string
    {
        $directory = static::directory();

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        return "{$directory}/{$databaseName}";
    }

    private function buildTemplateOnce(): string
    {
        $template = storage_path('framework/testing/tenant-template.sqlite');

        if (is_file($template) && filesize($template) > 0) {
            return $template;
        }

        if (!is_dir(dirname($template))) {
            mkdir(dirname($template), 0755, true);
        }

        $lock = fopen("{$template}.lock", 'c');

        if ($lock === false) {
            throw new \RuntimeException("Unable to open lock file for [{$template}].");
        }

        try {
            flock($lock, LOCK_EX);

            if (is_file($template) && filesize($template) > 0) {
                return $template;
            }

            file_put_contents($template, '');

            config(['database.connections.tenant_template.database' => $template]);

            Artisan::call('migrate', [
                '--database' => 'tenant_template',
                '--path'     => [database_path('migrations/tenant')],
                '--realpath' => true,
                '--force'    => true,
            ]);

            DB::disconnect('tenant_template');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $template;
    }
}
