<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\EntitlementPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InstallerSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Every migration must run, roll back and run again on the configured database (MySQL in CI). */
final class DatabaseMigrationsTest extends TestCase
{
    public function test_migrations_seed_roll_back_and_run_again(): void
    {
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('lab_projects'));
        $this->assertTrue(Schema::hasTable('website_drafts'));

        $this->seed(InstallerSeeder::class);
        $this->seed(InstallerSeeder::class); // seeders are safe to run twice
        $this->assertTrue(AccessRole::query()->where('slug', 'owner')->exists());
        $this->assertSame(1, EntitlementPlan::query()->where('slug', 'agency')->count());

        $ran = DB::table('migrations')->count();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $ran, '--force' => true]));
        $this->assertFalse(Schema::hasTable('lab_projects'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($ran, DB::table('migrations')->count());
    }

    public function test_tables_use_utf8mb4_on_mysql(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL only.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);

        $other = DB::table('information_schema.tables')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_collation', 'not like', 'utf8mb4%')
            ->pluck('table_name');

        $this->assertSame([], $other->all());
    }

    public function test_seeding_creates_no_owner_without_a_login_in_the_environment(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->count());
    }
}
