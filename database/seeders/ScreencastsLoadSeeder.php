<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Actions\Screencasts\GenerateScreenshotThumbnail;
use App\Models\Organization;
use App\Models\Screenshot;
use Exception;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Seeds a production-sized screencasts dataset to load-test the Screencasts page.
 * Not part of DatabaseSeeder: run it on demand with `php artisan db:seed --class=ScreencastsLoadSeeder`.
 *
 * Everything is deterministic (fixed ids, dates and formula-based values), so two databases seeded
 * from the same code hold the same rows and before/after measurements compare like with like.
 *
 * - "Load Corp" (load-corp) plus 4 noise organizations, 20 projects each, 701 users.
 * - Load Corp: owner, manager (projects 1-5), 298 members (3 projects each) and one heavy member
 *   with 3 years of history in all 20 projects. Noise organizations: 100 members each.
 * - Workdays with four 2-hour entries. Regular members: 120 days, a capture every 10 minutes.
 *   Heavy member: 1,096 days, a capture every 5 minutes. A third of the users have 2 displays.
 * - About 243k time entries and 4M screenshots. Every screenshot points to one of 12 generated
 *   2880×1800 images on the default disk, with its WebP thumbnail.
 *
 * Every user's password is "password". Logins: load-1000001@example.test (owner),
 * load-1000002@example.test (manager); the heavy member is "Heavy Henry".
 */
class ScreencastsLoadSeeder extends Seeder
{
    private const int FIRST_ORGANIZATION_ID = 900001;

    private const int NOISE_ORGANIZATIONS = 4;

    private const int POOL_SIZE = 12;

    private const string POOL_DIRECTORY = 'load-corp/screenshot/pool';

    private const string STAMP = '2026-11-14 00:00:00';

    private const string LAST_WORKDAY = '2026-11-13';

    /**
     * @throws Throwable
     */
    public function run(): void
    {
        throw_if(app()->isProduction(), RuntimeException::class, 'The screencasts load seeder must not run in production.');

        if (Organization::query()->whereKey(self::FIRST_ORGANIZATION_ID)->exists()) {
            $this->command->warn('Load Corp already exists, skipping the screencasts load seed.');

            return;
        }

        $this->storeImagePool();
        $this->seedOrganizations();

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        DB::statement('DROP TABLE IF EXISTS load_seed_numbers');
        DB::statement('DROP TABLE IF EXISTS load_seed_users');
        DB::statement('CREATE TABLE load_seed_numbers (n INT PRIMARY KEY)');
        DB::statement('SET SESSION cte_max_recursion_depth = 5000');
        DB::statement('INSERT INTO load_seed_numbers WITH RECURSIVE s(n) AS (SELECT 0 UNION ALL SELECT n + 1 FROM s WHERE n < 1199) SELECT n FROM s');

        try {
            $this->seedUsers();
            $this->seedProjects();
            $this->seedTimeEntries();
            $this->seedScreenshots();
        } finally {
            DB::statement('DROP TABLE IF EXISTS load_seed_numbers');
            DB::statement('DROP TABLE IF EXISTS load_seed_users');
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        DB::statement('ANALYZE TABLE users, organization_user, project_user, time_entries, screenshots');
    }

    /**
     * Generates the 12 pool images and their thumbnails through the same action that real uploads use.
     *
     * @throws Exception
     */
    private function storeImagePool(): void
    {
        $disk = (string) config('filesystems.default');

        foreach (range(1, self::POOL_SIZE) as $index) {
            $path = sprintf('%s/shot-%02d.jpg', self::POOL_DIRECTORY, $index);

            Storage::disk($disk)->put($path, $this->drawScreen($index));

            app(GenerateScreenshotThumbnail::class)->handle(new Screenshot(['disk' => $disk, 'path' => $path]));
        }
    }

    /** Draws a deterministic 2880×1800 "screen" with enough detail to weigh like a real capture (~335 KB). */
    private function drawScreen(int $index): string
    {
        $image = imagecreatetruecolor(2880, 1800);

        imagefill($image, 0, 0, $this->color($image, 240 - $index * 5, 242, 245));
        imagefilledrectangle($image, 0, 0, 2880, 120, $this->color($image, 30 + $index * 12, 40, 90));
        imagefilledrectangle($image, 0, 120, 420, 1800, $this->color($image, 225, 228, 235));

        foreach (range(0, 250) as $line) {
            $shade = ($line * 37 + $index * 11) % 160;

            imagestring($image, 5, 460 + ($line % 3) * 800, 150 + intdiv($line, 3) * 4 % 1600, str_repeat(chr(65 + ($line + $index) % 26), 12 + $line % 60), $this->color($image, $shade, $shade, $shade + 40));
        }

        foreach (range(0, 40) as $block) {
            $x = 460 + ($block * 173 + $index * 61) % 2200;
            $y = 160 + ($block * 241 + $index * 97) % 1450;

            imagefilledrectangle($image, $x, $y, $x + 180 + $block % 5 * 40, $y + 90 + $block % 4 * 30, $this->color($image, ($block * 53) % 255, ($block * 97 + $index * 20) % 255, ($block * 29) % 255));
        }

        ob_start();
        imagejpeg($image, null, 80);

        return (string) ob_get_clean();
    }

    /** Keeps each channel inside 0-255, the range GD accepts. */
    private function color(GdImage $image, int $red, int $green, int $blue): int
    {
        return (int) imagecolorallocate($image, max(0, min(255, $red)), max(0, min(255, $green)), max(0, min(255, $blue)));
    }

    /** Organizations go through the factory so the tenant pipeline creates their roles and permissions. */
    private function seedOrganizations(): void
    {
        Organization::factory()->create(['id' => self::FIRST_ORGANIZATION_ID, 'name' => 'Load Corp', 'slug' => 'load-corp', 'created_at' => self::STAMP, 'updated_at' => self::STAMP]);

        foreach (range(1, self::NOISE_ORGANIZATIONS) as $offset) {
            Organization::factory()->create([
                'id'         => self::FIRST_ORGANIZATION_ID + $offset,
                'name'       => 'Noise Org ' . ($offset + 1),
                'slug'       => 'noise-org-' . ($offset + 1),
                'created_at' => self::STAMP,
                'updated_at' => self::STAMP,
            ]);
        }
    }

    private function seedUsers(): void
    {
        DB::statement('CREATE TABLE load_seed_users (id BIGINT PRIMARY KEY, organization_id BIGINT, role VARCHAR(20) COLLATE utf8mb4_unicode_ci, heavy TINYINT, displays TINYINT)');
        DB::statement("INSERT INTO load_seed_users SELECT 1000001 + n, 900001, CASE n WHEN 0 THEN 'owner' WHEN 1 THEN 'manager' ELSE 'member' END, 0, IF(n % 3 = 0, 2, 1) FROM load_seed_numbers WHERE n < 300");
        DB::statement("INSERT INTO load_seed_users VALUES (1000999, 900001, 'member', 1, 2)");
        DB::statement("INSERT INTO load_seed_users SELECT 1001001 + n, 900002 + (n DIV 100), 'member', 0, IF(n % 3 = 0, 2, 1) FROM load_seed_numbers WHERE n < 400");

        DB::statement("
            INSERT INTO users (id, current_organization_id, name, email, avatar_path, email_verified_at, timezone, password, created_at, updated_at)
            SELECT id, organization_id,
                   CASE id WHEN 1000001 THEN 'Load Owner' WHEN 1000002 THEN 'Load Manager' WHEN 1000999 THEN 'Heavy Henry' ELSE CONCAT('Load User ', id) END,
                   CONCAT('load-', id, '@example.test'),
                   IF(id % 3 = 0, ?, NULL),
                   ?, 'America/Sao_Paulo', ?, ?, ?
            FROM load_seed_users
        ", [self::POOL_DIRECTORY . '/thumbnails/shot-01.webp', self::STAMP, Hash::make('password'), self::STAMP, self::STAMP]);

        DB::statement('
            INSERT INTO organization_user (organization_id, user_id, role_id, created_at, updated_at)
            SELECT u.organization_id, u.id, r.id, ?, ?
            FROM load_seed_users u JOIN roles r ON r.organization_id = u.organization_id AND r.slug = u.role
        ', [self::STAMP, self::STAMP]);
    }

    /** 20 projects per organization. Members join 3, the manager projects 1-5, the heavy member all 20. */
    private function seedProjects(): void
    {
        DB::statement('
            INSERT INTO projects (id, organization_id, name, is_calendar, created_at, updated_at)
            SELECT 9000000 + (o.id - 900000) * 100 + p.n + 1, o.id, CONCAT(\'Project \', p.n + 1), 0, ?, ?
            FROM organizations o JOIN load_seed_numbers p ON p.n < 20 WHERE o.id BETWEEN 900001 AND 900005
        ', [self::STAMP, self::STAMP]);

        DB::statement("
            INSERT INTO project_user (organization_id, project_id, user_id, created_at, updated_at)
            SELECT u.organization_id, 9000000 + (u.organization_id - 900000) * 100 + p.n + 1, u.id, ?, ?
            FROM load_seed_users u
            JOIN load_seed_numbers p ON p.n < 20
            WHERE (u.role = 'member' AND u.heavy = 0 AND p.n + 1 IN ((u.id % 20) + 1, ((u.id + 7) % 20) + 1, ((u.id + 13) % 20) + 1))
               OR (u.role = 'manager' AND p.n + 1 <= 5)
               OR u.heavy = 1
        ", [self::STAMP, self::STAMP]);
    }

    /** Workdays with four 2-hour entries (08-10, 10-12, 13-15, 15-17 UTC). */
    private function seedTimeEntries(): void
    {
        DB::statement("
            INSERT INTO time_entries (id, organization_id, project_id, task_id, source, user_id, started_at, ended_at, captured_seconds, tracked_seconds, created_at, updated_at)
            SELECT 50000000 + ROW_NUMBER() OVER (ORDER BY t.user_id, t.started_at), t.organization_id, t.project_id, NULL, 'tracked', t.user_id,
                   t.started_at, t.started_at + INTERVAL 2 HOUR, 7200, 7200, ?, ?
            FROM (
                SELECT u.id AS user_id, u.organization_id,
                       9000000 + (u.organization_id - 900000) * 100 + ((d.n + slot.n) % 20) + 1 AS project_id,
                       TIMESTAMP(DATE(?) - INTERVAL d.n DAY, '08:00:00') + INTERVAL (slot.n * 2 + IF(slot.n >= 2, 1, 0)) HOUR AS started_at
                FROM load_seed_users u
                JOIN load_seed_numbers d ON d.n < IF(u.heavy = 1, 1096, 120)
                JOIN load_seed_numbers slot ON slot.n < 4
                WHERE u.role <> 'owner' AND DAYOFWEEK(DATE(?) - INTERVAL d.n DAY) NOT IN (1, 7)
            ) t
        ", [self::STAMP, self::STAMP, self::LAST_WORKDAY, self::LAST_WORKDAY]);
    }

    /** Regular members every 10 minutes, the heavy member every 5; about 1% of the captures are discarded. */
    private function seedScreenshots(): void
    {
        DB::statement("
            INSERT INTO screenshots (id, organization_id, user_id, tracking_session_period_id, time_entry_id, captured_at, duration_seconds,
                keyboard_activity_percent, mouse_activity_percent, keystrokes, mouse_movements, disk, path, thumbnail_path, display_index, deleted_at, created_at, updated_at)
            SELECT 100000000 + (te.id - 50000000) * 48 + c.n * 2 + disp.n, te.organization_id, te.user_id, 1, te.id,
                   te.started_at + INTERVAL (c.n * IF(u.heavy = 1, 300, 600) + te.id % 50) SECOND,
                   IF(u.heavy = 1, 300, 600),
                   IF((te.id + c.n) % 29 = 0, NULL, (te.id * 7 + c.n * 13) % 100),
                   IF((te.id + c.n) % 29 = 0, NULL, (te.id * 11 + c.n * 17) % 100),
                   IF((te.id + c.n) % 23 = 0, NULL, (te.id * 31 + c.n * 101) % 3000),
                   IF((te.id + c.n) % 23 = 0, NULL, (te.id * 37 + c.n * 211) % 9000),
                   ?,
                   CONCAT(?, '/shot-', LPAD(1 + (te.id + c.n * 5 + disp.n) % 12, 2, '0'), '.jpg'),
                   CONCAT(?, '/thumbnails/shot-', LPAD(1 + (te.id + c.n * 5 + disp.n) % 12, 2, '0'), '.webp'),
                   disp.n + 1,
                   IF((te.id * 3 + c.n) % 97 = 0, ?, NULL),
                   ?, ?
            FROM time_entries te
            JOIN load_seed_users u ON u.id = te.user_id
            JOIN load_seed_numbers c ON c.n < IF(u.heavy = 1, 24, 12)
            JOIN load_seed_numbers disp ON disp.n < u.displays
            WHERE te.id >= 50000000
        ", [(string) config('filesystems.default'), self::POOL_DIRECTORY, self::POOL_DIRECTORY, self::STAMP, self::STAMP, self::STAMP]);
    }
}
