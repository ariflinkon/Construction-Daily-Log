<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('company_id')->nullable()->index();
            $table->uuid('user_id')->nullable();
            $table->string('action', 60);
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->string('name', 60)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->uuid('user_id');
            $table->uuid('company_id');
            $table->string('key', 100);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable();
            // The whole answer, encrypted, because a share link shows its address only once.
            $table->longText('response')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->unique(['user_id', 'company_id', 'key']);
        });

        // The newest change of every record, for apps that keep a copy. The id is the cursor.
        Schema::create('change_feed', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('project_id')->nullable();
            // Set when only one person has to know, such as being taken off a project.
            $table->uuid('user_id')->nullable();
            $table->string('entity', 16);
            $table->uuid('entity_id');
            $table->string('change', 8);
            $table->timestamp('created_at', 3)->useCurrent();
            $table->index(['company_id', 'id']);
            $table->index(['entity', 'entity_id']);
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('text_bn', 500);
            $table->string('text_en', 500);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            // Values for the sentence, which is written in the reader's language when it is shown.
            $table->json('data');
            $table->uuid('daily_log_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'company_id', 'read_at']);
        });

        Schema::create('exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('waiting');
            $table->json('files')->nullable();
            // Where the next piece of work starts, because one job may not take long.
            $table->json('cursor')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['exports', 'notifications', 'announcements', 'change_feed', 'idempotency_keys', 'settings', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
