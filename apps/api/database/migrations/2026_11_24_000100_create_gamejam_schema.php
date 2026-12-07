<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE registrations (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                mode text NOT NULL,
                ip_hash text NOT NULL,
                gdpr_consent_at timestamp with time zone NOT NULL,
                health_consent_at timestamp with time zone,
                consent_version text DEFAULT '2027-01' NOT NULL,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE INDEX registrations_ip_created_idx ON registrations USING btree (ip_hash, created_at);

            CREATE TABLE teams (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                name text NOT NULL,
                origin text NOT NULL,
                notes text,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE UNIQUE INDEX teams_name_lower_uq ON teams USING btree (lower(name));

            CREATE TABLE participants (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                registration_id uuid NOT NULL REFERENCES registrations(id) ON DELETE CASCADE,
                team_id uuid REFERENCES teams(id) ON DELETE SET NULL,
                origin text NOT NULL,
                is_leader boolean DEFAULT false NOT NULL,
                first_name text NOT NULL,
                last_name text NOT NULL,
                email text,
                age integer NOT NULL,
                school_type text NOT NULL,
                school_name text NOT NULL,
                focus text[] NOT NULL,
                focus_note text,
                allergies text,
                guardian_name text,
                guardian_contact text,
                guardian_consent boolean DEFAULT false NOT NULL,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE INDEX participants_team_idx ON participants USING btree (team_id);
            CREATE UNIQUE INDEX participants_email_lower_uq ON participants USING btree (lower(email)) WHERE email IS NOT NULL;

            CREATE TABLE login_attempts (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                ip_hash text NOT NULL,
                success boolean NOT NULL,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE INDEX login_attempts_ip_created_idx ON login_attempts USING btree (ip_hash, created_at);
            CREATE INDEX login_attempts_fail_created_idx ON login_attempts USING btree (created_at) WHERE success = false;

            CREATE TABLE registration_attempts (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                ip_hash text NOT NULL,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE INDEX registration_attempts_ip_created_idx ON registration_attempts USING btree (ip_hash, created_at);

            CREATE TABLE admin_state (
                id integer PRIMARY KEY NOT NULL,
                sessions_valid_after timestamp with time zone NOT NULL
            );
            INSERT INTO admin_state (id, sessions_valid_after) VALUES (1, to_timestamp(0)) ON CONFLICT (id) DO NOTHING;

            CREATE TABLE admin_audit (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid() NOT NULL,
                action text NOT NULL,
                ip_hash text NOT NULL,
                created_at timestamp with time zone DEFAULT now() NOT NULL
            );
            CREATE INDEX admin_audit_created_idx ON admin_audit USING btree (created_at);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS participants;
            DROP TABLE IF EXISTS teams;
            DROP TABLE IF EXISTS registrations;
            DROP TABLE IF EXISTS login_attempts;
            DROP TABLE IF EXISTS registration_attempts;
            DROP TABLE IF EXISTS admin_state;
            DROP TABLE IF EXISTS admin_audit;
        SQL);
    }
};
