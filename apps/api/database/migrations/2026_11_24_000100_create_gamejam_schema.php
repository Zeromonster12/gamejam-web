<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $id = fn (Blueprint $t) => $t->uuid('id')->default(DB::raw('uuid()'))->primary();
        $created = fn (Blueprint $t) => $t->timestamp('created_at', 6)->useCurrent();

        Schema::create('registrations', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->string('mode', 16);
            $t->string('ip_hash', 64);
            $t->timestamp('gdpr_consent_at', 6);
            $t->timestamp('health_consent_at', 6)->nullable();
            $t->string('consent_version', 32)->default('2027-01');
            $created($t);
            $t->index(['ip_hash', 'created_at'], 'registrations_ip_created_idx');
        });

        Schema::create('teams', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->string('name');
            $t->string('name_key')->collation('utf8mb4_bin')->storedAs('lower(`name`)');
            $t->string('origin', 16);
            $t->text('notes')->nullable();
            $created($t);
            $t->unique('name_key', 'teams_name_key_unique');
        });

        Schema::create('participants', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->foreignUuid('registration_id')->constrained('registrations')->cascadeOnDelete();
            $t->foreignUuid('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $t->string('origin', 16);
            $t->boolean('is_leader')->default(false);
            $t->string('first_name');
            $t->string('last_name');
            $t->string('email', 254)->nullable();
            $t->string('email_key', 254)->nullable()->collation('utf8mb4_bin')->storedAs('lower(`email`)');
            $t->unsignedSmallInteger('age');
            $t->string('school_type', 16);
            $t->string('school_name');
            $t->json('focus');
            $t->text('focus_note')->nullable();
            $t->text('allergies')->nullable();
            $t->string('guardian_name')->nullable();
            $t->string('guardian_contact')->nullable();
            $t->boolean('guardian_consent')->default(false);
            $created($t);
            $t->index('team_id', 'participants_team_idx');
            $t->unique('email_key', 'participants_email_key_unique');
        });

        Schema::create('login_attempts', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->string('ip_hash', 64);
            $t->boolean('success');
            $created($t);
            $t->index(['ip_hash', 'created_at'], 'login_attempts_ip_created_idx');
            $t->index(['success', 'created_at'], 'login_attempts_success_created_idx');
        });

        Schema::create('registration_attempts', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->string('ip_hash', 64);
            $created($t);
            $t->index(['ip_hash', 'created_at'], 'registration_attempts_ip_created_idx');
        });

        Schema::create('admin_audit', function (Blueprint $t) use ($id, $created) {
            $id($t);
            $t->string('action', 32);
            $t->string('ip_hash', 64);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $created($t);
            $t->index('created_at', 'admin_audit_created_idx');
            $t->index('user_id', 'admin_audit_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('registration_attempts');
        Schema::dropIfExists('admin_audit');
    }
};
