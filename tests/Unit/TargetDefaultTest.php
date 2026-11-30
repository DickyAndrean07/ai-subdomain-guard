<?php

namespace Tests\Unit;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TargetDefaultTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]);
    }

    private function restoreLegacyDefaultForTest(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->change();
        });
    }

    public function test_query_builder_defaults_to_inactive(): void
    {
        $id = DB::table('targets')->insertGetId(['host' => 'query.example.org']);
        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => false]);
    }

    public function test_eloquent_defaults_to_inactive_before_and_after_saving(): void
    {
        $target = new Target(['host' => 'eloquent.example.org']);
        $this->assertFalse($target->is_active);
        $target->save();
        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_factory_defaults_to_inactive(): void
    {
        $target = Target::factory()->create();
        $this->assertFalse($target->is_active);
        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_explicitly_active_targets_remain_active(): void
    {
        $id = DB::table('targets')->insertGetId(['host' => 'active-query.example.org', 'is_active' => true]);
        $model = Target::create(['host' => 'active-model.example.org', 'is_active' => true]);
        $factory = Target::factory()->create(['is_active' => true]);

        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => true]);
        $this->assertTrue($model->fresh()->is_active);
        $this->assertTrue($factory->fresh()->is_active);
    }

    public function test_upgrade_preserves_history_foreign_keys_and_indexes(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        $this->restoreLegacyDefaultForTest();
        $target = Target::factory()->create(['is_active' => true]);
        $inactive = Target::factory()->create(['is_active' => false]);
        $scan = Scan::factory()->create(['target_id' => $target->id]);
        $observation = Observation::factory()->create(['scan_id' => $scan->id]);
        $finding = Finding::factory()->create(['target_id' => $target->id]);
        $occurrence = FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scan->id, 'observation_id' => $observation->id]);
        $indexes = DB::select("select name, sql from sqlite_master where type = 'index' and tbl_name = 'targets' order by name");

        $migration->up();

        $this->assertTrue($target->fresh()->is_active);
        $this->assertFalse($inactive->fresh()->is_active);
        $this->assertDatabaseHas('scans', ['id' => $scan->id, 'target_id' => $target->id]);
        $this->assertDatabaseHas('observations', ['id' => $observation->id, 'scan_id' => $scan->id]);
        $this->assertDatabaseHas('findings', ['id' => $finding->id, 'target_id' => $target->id]);
        $this->assertDatabaseHas('finding_occurrences', ['id' => $occurrence->id, 'finding_id' => $finding->id, 'scan_id' => $scan->id, 'observation_id' => $observation->id]);
        $this->assertEquals($indexes, DB::select("select name, sql from sqlite_master where type = 'index' and tbl_name = 'targets' order by name"));
        $this->assertSame([], DB::select('pragma foreign_key_check'));
        $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
        $id = DB::table('targets')->insertGetId(['host' => 'upgraded.example.org']);
        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => false]);

        try {
            $target->delete();
            $this->fail('A target with history must not be deleted.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('FOREIGN KEY constraint failed', $exception->getMessage());
        }

    }

    public function test_rebuild_rejects_existing_transactions(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        foreach ([false, true] as $raw) {
            $connection = DB::connection();
            $raw ? $connection->getPdo()->beginTransaction() : $connection->beginTransaction();
            try {
                $migration->up();
                $this->fail('Existing transactions must be rejected.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('existing SQLite transaction', $exception->getMessage());
                $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
            } finally {
                $raw ? $connection->getPdo()->rollBack() : $connection->rollBack();
            }
        }
    }

    public function test_rebuild_rejects_triggers_without_losing_them(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        foreach (['', 'temp '] as $type) {
            DB::unprepared("create {$type}trigger target_test after insert on targets begin select 1; end");
            try {
                $migration->up();
                $this->fail('Triggers must be rejected.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('SQLite triggers', $exception->getMessage());
            }
            $catalog = $type === '' ? 'sqlite_master' : 'sqlite_temp_master';
            $this->assertCount(1, DB::select("select name from {$catalog} where type = 'trigger' and name = 'target_test'"));
            $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
            DB::unprepared('drop trigger target_test');
        }
    }

    public function test_rebuild_rolls_back_after_a_failure_during_table_replacement(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        $this->restoreLegacyDefaultForTest();
        $target = Target::factory()->create(['is_active' => true]);
        $scan = Scan::factory()->create(['target_id' => $target->id]);
        DB::table('targets')->insert(['id' => 100, 'host' => 'deleted.example.org']);
        DB::table('targets')->where('id', 100)->delete();
        $indexes = DB::select("select name, sql from sqlite_master where type = 'index' and tbl_name = 'targets' order by name");
        DB::listen(function (QueryExecuted $event) {
            if (strtolower($event->sql) === 'drop table "targets"') {
                throw new \RuntimeException('Injected failure after drop');
            }
        });

        try {
            $migration->up();
            $this->fail('Injected failure must interrupt the migration.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Injected failure after drop', $exception->getMessage());
        }
        $this->assertDatabaseHas('targets', ['id' => $target->id, 'is_active' => true]);
        $this->assertDatabaseHas('scans', ['id' => $scan->id, 'target_id' => $target->id]);
        $this->assertEquals($indexes, DB::select("select name, sql from sqlite_master where type = 'index' and tbl_name = 'targets' order by name"));
        $this->assertSame([], DB::select('pragma foreign_key_check'));
        $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
        $id = DB::table('targets')->insertGetId(['host' => 'rollback.example.org']);
        $this->assertGreaterThan(100, $id);
        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => true]);
    }

    public function test_foreign_key_violation_aborts_rebuild_and_restores_original_setting(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        $this->restoreLegacyDefaultForTest();
        DB::statement('pragma foreign_keys = off');
        Scan::factory()->create(['target_id' => 999]);
        DB::statement('pragma foreign_keys = on');

        try {
            $migration->up();
            $this->fail('Foreign key violations must prevent commit.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('foreign key check failed', $exception->getMessage());
        }
        $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
        $this->assertCount(1, DB::select('pragma foreign_key_check'));
        $id = DB::table('targets')->insertGetId(['host' => 'violation.example.org']);
        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => true]);
    }

    public function test_rebuild_restores_disabled_foreign_keys(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        DB::statement('pragma foreign_keys = off');
        $migration->up();
        $this->assertSame(0, (int) DB::scalar('pragma foreign_keys'));
    }

    public function test_rebuild_preserves_deleted_highest_target_id(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        DB::table('targets')->insert(['id' => 10, 'host' => 'kept.example.org']);
        DB::table('targets')->insert(['id' => 100, 'host' => 'deleted.example.org']);
        DB::table('targets')->where('id', 100)->delete();

        $migration->up();

        $id = DB::table('targets')->insertGetId(['host' => 'next.example.org']);
        $this->assertGreaterThan(100, $id);
    }

    public function test_rebuild_preserves_sequence_when_all_targets_were_deleted(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        DB::table('targets')->insert(['id' => 100, 'host' => 'deleted.example.org']);
        DB::table('targets')->where('id', 100)->delete();

        $migration->up();

        $id = DB::table('targets')->insertGetId(['host' => 'next.example.org']);
        $this->assertGreaterThan(100, $id);
    }

    public function test_rollback_is_refused_without_changing_default_or_sequence(): void
    {
        $migration = require database_path('migrations/2026_11_30_000002_default_targets_inactive.php');
        DB::table('targets')->insert(['id' => 100, 'host' => 'deleted.example.org']);
        DB::table('targets')->where('id', 100)->delete();

        try {
            $migration->down();
            $this->fail('Rollback must be refused.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Rollback refused', $exception->getMessage());
        }

        $id = DB::table('targets')->insertGetId(['host' => 'after-refused-rollback.example.org']);
        $this->assertGreaterThan(100, $id);
        $this->assertDatabaseHas('targets', ['id' => $id, 'is_active' => false]);
    }
}
