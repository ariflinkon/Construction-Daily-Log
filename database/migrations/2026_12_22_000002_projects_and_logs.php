<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name_bn');
            $table->string('name_en')->nullable();
            $table->string('client')->nullable();
            $table->string('consultant')->nullable();
            $table->string('location', 500)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 16)->default('active');
            // Names and words of this site, given to the AI as hints and never as instructions.
            $table->json('glossary_terms')->nullable();
            $table->unsignedInteger('last_number')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('project_user', function (Blueprint $table): void {
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['project_id', 'user_id']);
        });

        Schema::create('daily_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->date('log_date');
            $table->string('shift', 16)->default('full_day');
            $table->string('log_type', 16)->default('normal');
            $table->string('no_work_reason', 24)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('language', 2)->default('bn');
            $table->text('summary_bn')->nullable();
            $table->text('summary_en')->nullable();
            $table->string('weather', 16)->nullable();
            $table->string('weather_note', 300)->nullable();
            $table->decimal('hours_lost', 4, 1)->nullable();
            $table->text('capture_notes')->nullable();
            $table->json('open_questions')->nullable();
            // Texts in the other language: {"en": {"source sentence hash": "text"}}.
            $table->json('translations')->nullable();
            $table->foreignUuid('carried_from')->nullable();
            // The allowance this log used, so it is counted once and can be given back: {"period": "2026-12"}.
            $table->json('ai_charge')->nullable();
            $table->unsignedTinyInteger('process_count')->default(0);
            $table->string('problem', 40)->nullable();
            $table->timestamp('processing_since')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('return_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'log_date', 'shift']);
            $table->unique(['project_id', 'number']);
            $table->index(['company_id', 'log_date']);
            $table->index(['status', 'processing_since']);
        });

        // Every row of every list of Appendix A. The fields of a section are in App\Modules\Logs\Sections.
        Schema::create('log_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->string('section', 16);
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('data');
            $table->string('source_type', 8)->default('user');
            $table->uuid('source_id')->nullable();
            $table->unsignedInteger('start_ms')->nullable();
            $table->unsignedInteger('end_ms')->nullable();
            $table->string('spoken', 500)->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->boolean('needs_check')->default(false);
            // A row a person wrote or changed is never replaced by the AI.
            $table->boolean('edited')->default(false);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->index(['daily_log_id', 'section', 'position']);
        });

        // What each approved revision said, word for word.
        Schema::create('log_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->json('content');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamps();
            $table->unique(['daily_log_id', 'revision']);
        });

        Schema::create('uploads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);
            $table->unsignedInteger('bytes');
            $table->string('sha256', 64);
            $table->unsignedSmallInteger('parts');
            $table->json('received');
            $table->json('meta')->nullable();
            $table->string('status', 12)->default('open');
            // The voice note or photo this became.
            $table->uuid('media_id')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('voice_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            // Null once the sound was deleted at the end of its keeping time. The words stay.
            $table->string('path')->nullable();
            $table->string('mime', 40);
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('duration_ms');
            $table->string('sha256', 64);
            $table->string('language', 8)->nullable();
            $table->longText('transcript')->nullable();
            $table->json('segments')->nullable();
            $table->boolean('transcript_edited')->default(false);
            $table->string('charged_period', 60)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();
            $table->index(['daily_log_id', 'position']);
        });

        Schema::create('photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('path');
            $table->string('thumb_path');
            $table->unsignedInteger('bytes');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('sha256', 64);
            $table->string('caption_bn', 500)->nullable();
            $table->string('caption_en', 500)->nullable();
            $table->boolean('caption_edited')->default(false);
            $table->string('category', 16)->nullable();
            $table->string('related_section', 16)->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->boolean('needs_check')->default(false);
            $table->boolean('include_in_report')->default(true);
            $table->timestamp('taken_at')->nullable();
            // Where the time came from: exif, phone or upload.
            $table->string('taken_from', 8)->default('upload');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->index(['daily_log_id', 'position']);
        });
    }

    public function down(): void
    {
        foreach (['photos', 'voice_notes', 'uploads', 'log_revisions', 'log_items', 'daily_logs', 'project_user', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
