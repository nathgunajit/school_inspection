<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026: VSK (Vidya Samiksha Kendra) users.
 * - users.level gains 'vsk' (created by the State Admin, never registered; district scope, Cluster inspections only)
 * - the 'vsk' role: view_reports + export_excel (no conduct_inspections)
 * - vsk_calls: video calls (Jitsi rooms) between a VSK user and a CRCC (Cluster officer), now or scheduled
 * - inspection_vsk_notes: VSK follow-up remarks on a submitted inspection (general, or on a question answered No);
 *   the inspection's own answers and remarks are never changed
 */
return new class extends Migration
{
    private const OLD = ['state_admin', 'state', 'district', 'block', 'cluster'];

    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->enum('level', [...self::OLD, 'vsk'])->change());

        $now = now();
        $roleId = DB::table('roles')->where('slug', 'vsk')->value('id')
            ?? DB::table('roles')->insertGetId(['slug' => 'vsk', 'name' => 'VSK (Vidya Samiksha Kendra)', 'created_at' => $now, 'updated_at' => $now]);
        foreach (DB::table('permissions')->whereIn('slug', ['view_reports', 'export_excel'])->pluck('id') as $pid) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $pid]);
        }

        Schema::create('vsk_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vsk_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('crcc_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('inspection_id')->nullable()->constrained('inspections')->nullOnDelete();
            $t->dateTime('scheduled_at'); // dateTime, not timestamp: no ON UPDATE on MySQL (CLAUDE.md rule 8)
            $t->string('room', 64)->unique(); // random Jitsi room name, no names or school data in it
            $t->string('status', 20)->default('scheduled'); // scheduled | completed | cancelled
            $t->string('agenda', 500)->nullable();
            $t->text('outcome')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->dateTime('completed_at')->nullable();
            $t->dateTime('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['vsk_user_id', 'scheduled_at']);
            $t->index(['crcc_user_id', 'scheduled_at']);
        });

        Schema::create('inspection_vsk_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('vsk_call_id')->nullable()->constrained('vsk_calls')->nullOnDelete();
            $t->string('question_code', 30)->nullable(); // null = a general remark on the inspection
            $t->text('body');
            $t->timestamps();
            $t->index(['inspection_id', 'question_code']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // database-level checks (pattern of 2026_12_04_000001); new tables, so no existing rows can break them
            DB::statement("ALTER TABLE `vsk_calls` ADD CONSTRAINT `chk_vsk_calls_status` CHECK (`status` IN ('scheduled','completed','cancelled'))");
            // inspections.officer_level: VSK never inspects, so its check (chk_inspections_officer_level) stays as it is
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_vsk_notes');
        Schema::dropIfExists('vsk_calls');
        if ($roleId = DB::table('roles')->where('slug', 'vsk')->value('id')) {
            DB::table('role_permissions')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
        DB::table('users')->where('level', 'vsk')->update(['level' => 'district', 'status' => 'inactive']);
        Schema::table('users', fn (Blueprint $t) => $t->enum('level', self::OLD)->change());
    }
};
