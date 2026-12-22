<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per piece of work. The key makes sure the same work is never paid for twice.
        Schema::create('ai_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->constrained()->cascadeOnDelete();
            $table->string('step', 12);
            $table->string('subject', 64)->nullable();
            $table->string('idempotency_key', 64)->unique();
            // Which records the work is about, where one name is not enough.
            $table->json('input')->nullable();
            // waiting, running, done, failed, budget (waits for tomorrow's budget) or stopped (a newer attempt took over)
            $table->string('status', 12)->default('waiting');
            $table->string('provider', 24)->nullable();
            $table->string('model', 60)->nullable();
            $table->string('prompt_version', 12)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('audio_seconds', 8, 1)->default(0);
            $table->decimal('cost_usd', 12, 8)->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('error_code', 40)->nullable();
            // The answer, encrypted. Cleared after 30 days.
            $table->longText('result')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['daily_log_id', 'step']);
            $table->index(['status', 'started_at']);
            $table->index(['company_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('daily_log_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('report_type', 8);
            $table->string('language', 2);
            $table->unsignedSmallInteger('revision')->default(1);
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('draft')->default(false);
            // waiting, building, ready or failed
            $table->string('status', 12)->default('waiting');
            // Everything the PDF shows, so it can be drawn again and never changes.
            $table->json('content');
            $table->string('content_hash', 64);
            $table->string('verification_hash', 43)->unique();
            $table->boolean('translated')->default(true);
            $table->string('file_name', 200);
            $table->string('path')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->unsignedSmallInteger('pages')->nullable();
            $table->string('problem', 40)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'content_hash']);
            $table->index(['daily_log_id', 'revision']);
            $table->index(['project_id', 'report_type']);
        });

        Schema::create('share_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('report_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('acknowledgements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('report_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('share_link_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('organisation', 160)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        // Each different answer of the main site about a licence, for support.
        Schema::create('access_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->json('access')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('usage_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 24);
            $table->string('period', 60);
            $table->unsignedBigInteger('used')->default(0);
            // Given by an administrator for this period only.
            $table->unsignedBigInteger('extra')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'feature', 'period']);
        });

        Schema::create('usage_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 24);
            $table->string('period', 60);
            $table->bigInteger('amount');
            $table->string('reason', 24);
            $table->uuid('subject_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('app_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 32);
            $table->string('public_key', 90);
            $table->string('platform', 16);
            $table->string('name', 120);
            $table->string('app_version', 20)->nullable();
            // The number of this device in the License Panel.
            $table->unsignedBigInteger('panel_device')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('signed_out_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'device_id']);
        });

        Schema::create('app_auth_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code_hash', 64)->unique();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 60);
            $table->string('redirect_uri', 200);
            $table->string('challenge', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('app_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('app_device_id')->constrained()->cascadeOnDelete();
            $table->string('access_hash', 64)->unique();
            $table->timestamp('access_expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason', 24)->nullable();
            $table->timestamps();
        });

        // Every refresh token ever given to a session, so a used one that comes back is noticed.
        Schema::create('app_refresh_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('app_session_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['app_refresh_tokens', 'app_sessions', 'app_auth_codes', 'app_devices', 'usage_events', 'usage_counters', 'access_snapshots', 'acknowledgements', 'share_links', 'reports', 'ai_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
