<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE admin_audit ADD COLUMN user_id bigint REFERENCES users(id) ON DELETE SET NULL;
            CREATE INDEX admin_audit_user_idx ON admin_audit USING btree (user_id);
            DROP TABLE IF EXISTS admin_state;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS admin_audit_user_idx;
            ALTER TABLE admin_audit DROP COLUMN IF EXISTS user_id;
            CREATE TABLE IF NOT EXISTS admin_state (
                id integer PRIMARY KEY NOT NULL,
                sessions_valid_after timestamp with time zone NOT NULL
            );
            INSERT INTO admin_state (id, sessions_valid_after) VALUES (1, to_timestamp(0)) ON CONFLICT (id) DO NOTHING;
        SQL);
    }
};
