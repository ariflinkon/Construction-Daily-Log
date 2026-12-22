<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What reaches people and programs outside: client pages, phones, e-mails, keys and webhooks. */
return new class extends Migration
{
    public function up(): void
    {
        // Choices of a company: tax rates, approval limits, who gets e-mails.
        Schema::create('company_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('portals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('token_hash', 64)->unique();
            // Encrypted, so the owner can copy the address again.
            $table->text('token');
            $table->string('pin_hash');
            $table->json('parts');
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('api_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('token_hash', 64)->unique();
            $table->string('hint', 8);
            $table->boolean('can_write')->default(false);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhooks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->text('secret');
            $table->json('events');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('failures')->default(0);
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->timestamp('last_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->json('payload');
            $table->string('status', 12)->default('waiting');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('answer')->nullable();
            $table->timestamps();
            $table->index(['webhook_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('push_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint_hash', 64);
            $table->text('subscription');
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'endpoint_hash']);
        });

        // A reminder that was given once is not given again.
        Schema::create('alert_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('mark', 120);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'mark']);
        });

        Schema::create('weather_days', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->date('on_date');
            $table->json('data');
            $table->timestamps();
            $table->unique(['project_id', 'on_date']);
        });

        // Papers read by the AI outside a daily log: receipts and delivery notes.
        Schema::create('paper_reads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 24);
            $table->string('model', 60);
            $table->string('status', 12);
            $table->decimal('cost_usd', 12, 8)->default(0);
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['paper_reads', 'weather_days', 'alert_marks', 'push_devices', 'webhook_deliveries', 'webhooks', 'api_keys', 'portals', 'company_options'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
