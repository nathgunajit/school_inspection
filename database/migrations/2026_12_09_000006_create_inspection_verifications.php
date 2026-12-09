<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "inspection verification form against the inspection filled, remarks, extra questions like
 * which TLM"): a VSK user verifies a CRCC's submitted inspection item by item (correct / not correct / not checked, the
 * right value and a remark), answers the extra verification questions (VER_xx) and gives an overall result. The
 * inspection itself is never changed (domain rule 4). One verification per VSK user per inspection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_verifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('vsk_call_id')->nullable()->constrained('vsk_calls')->nullOnDelete();
            $t->string('status', 10)->default('draft');   // draft | submitted
            $t->string('result', 30)->nullable();         // verified | verified_with_corrections | not_verified
            $t->text('overall_remark')->nullable();
            $t->unsignedSmallInteger('correct_count')->default(0);
            $t->unsignedSmallInteger('incorrect_count')->default(0);
            $t->unsignedSmallInteger('unchecked_count')->default(0);
            $t->dateTime('submitted_at')->nullable();
            $t->timestamps();
            $t->unique(['inspection_id', 'user_id']);
            $t->index(['user_id', 'status']);
        });
        Schema::create('inspection_verification_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('verification_id')->constrained('inspection_verifications')->cascadeOnDelete();
            $t->string('item_key', 80);
            $t->string('status', 12)->nullable(); // correct | incorrect | not_checked (null: an extra question's answer)
            $t->text('value')->nullable();
            $t->text('remark')->nullable();
            $t->unique(['verification_id', 'item_key']);
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `inspection_verifications` ADD CONSTRAINT `chk_iv_status` CHECK (`status` IN ('draft','submitted'))");
            DB::statement("ALTER TABLE `inspection_verifications` ADD CONSTRAINT `chk_iv_result` CHECK (`result` IS NULL OR `result` IN ('verified','verified_with_corrections','not_verified'))");
            DB::statement("ALTER TABLE `inspection_verification_items` ADD CONSTRAINT `chk_ivi_status` CHECK (`status` IS NULL OR `status` IN ('correct','incorrect','not_checked'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_verification_items');
        Schema::dropIfExists('inspection_verifications');
    }
};
