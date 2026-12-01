<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** 01-12-2026: the background Downloads page was removed (downloads are made in the request); its table and files go. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('export_jobs');
        Storage::disk('private')->deleteDirectory('exports');
    }

    public function down(): void
    {
        // the table as created by 2026_11_26_000001 (its files are not restored)
        Schema::create('export_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('route_name', 80);
            $table->text('url');
            $table->string('title', 150);
            $table->string('status', 12)->default('queued');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at'], 'export_jobs_user_status_idx');
            $table->index('created_at');
        });
    }
};
