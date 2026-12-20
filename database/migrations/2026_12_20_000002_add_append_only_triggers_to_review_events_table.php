<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Block all UPDATEs on review_events EXCEPT the exact FK `ON DELETE SET NULL`
            // on actor_id when the referenced user row has already been deleted, while
            // every audit field (finding_id, actor_identifier, from_status, to_status, note, created_at)
            // remains strictly immutable.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS review_events_prevent_update
                BEFORE UPDATE ON review_events
                WHEN NOT (
                    NEW.id = OLD.id
                    AND NEW.finding_id = OLD.finding_id
                    AND NEW.actor_identifier = OLD.actor_identifier
                    AND NEW.from_status = OLD.from_status
                    AND NEW.to_status = OLD.to_status
                    AND NEW.note = OLD.note
                    AND NEW.created_at = OLD.created_at
                    AND OLD.actor_id IS NOT NULL
                    AND NEW.actor_id IS NULL
                    AND NOT EXISTS (SELECT 1 FROM users WHERE id = OLD.actor_id)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'review_events bersifat append-only dan tidak dapat diubah.');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER IF NOT EXISTS review_events_prevent_delete
                BEFORE DELETE ON review_events
                BEGIN
                    SELECT RAISE(ABORT, 'review_events bersifat append-only dan tidak dapat dihapus.');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS review_events_prevent_update;');
            DB::unprepared('DROP TRIGGER IF EXISTS review_events_prevent_delete;');
        }
    }
};
