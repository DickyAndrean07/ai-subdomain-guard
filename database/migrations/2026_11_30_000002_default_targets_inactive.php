<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $this->changeDefault(false);
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback refused: restoring the active default would be unsafe.');
    }

    private function changeDefault(bool $default): void
    {
        $connection = DB::connection($this->getConnection());
        $change = fn () => $connection->getSchemaBuilder()->table('targets', function (Blueprint $table) use ($default) {
            $table->boolean('is_active')->default($default)->change();
        });

        if ($connection->getDriverName() !== 'sqlite') {
            $change();

            return;
        }

        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new RuntimeException('Cannot rebuild targets inside an existing SQLite transaction.');
        }

        $foreignKeysEnabled = (bool) $connection->scalar('pragma foreign_keys');
        try {
            $connection->statement('pragma foreign_keys = off');
            if ((int) $connection->scalar('pragma foreign_keys') !== 0) {
                throw new RuntimeException('Could not disable SQLite foreign keys before rebuilding targets.');
            }

            $connection->transaction(function () use ($connection, $change) {
                $triggers = $connection->select("select name from sqlite_master where type = 'trigger' and tbl_name = 'targets' union all select name from sqlite_temp_master where type = 'trigger' and tbl_name = 'targets'");
                if ($triggers !== []) {
                    throw new RuntimeException('Cannot rebuild targets with SQLite triggers; preserve them manually first.');
                }

                $sequence = $connection->table('sqlite_sequence')->where('name', 'targets')->value('seq');
                $change();
                if ($sequence !== null) {
                    $connection->update('update sqlite_sequence set seq = max(seq, ?) where name = ?', [$sequence, 'targets']);
                    $connection->insert('insert into sqlite_sequence (name, seq) select ?, ? where not exists (select 1 from sqlite_sequence where name = ?)', ['targets', $sequence, 'targets']);
                }
                if ($connection->select('pragma foreign_key_check') !== []) {
                    throw new RuntimeException('SQLite foreign key check failed; targets rebuild rolled back.');
                }
            });
        } finally {
            $connection->statement('pragma foreign_keys = '.($foreignKeysEnabled ? 'on' : 'off'));
        }
    }
};
