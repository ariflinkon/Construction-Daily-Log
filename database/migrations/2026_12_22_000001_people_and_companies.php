<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The account on geckox.net. Its id never changes; the name and email may.
            $table->unsignedBigInteger('geckox_id')->unique();
            $table->string('name');
            $table->string('email')->index();
            $table->boolean('email_verified')->default(false);
            $table->string('phone', 20)->nullable();
            $table->string('locale', 2)->default('bn');
            $table->string('digits', 2)->default('bn');
            $table->boolean('admin')->default(false);
            // What the main site last said about the licence this person owns.
            $table->json('access')->nullable();
            $table->timestamp('access_checked_at')->nullable();
            $table->timestamp('ai_consent_at')->nullable();
            $table->uuid('current_company_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->uuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->unique()->constrained('users');
            $table->string('name');
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason')->nullable();
            // GeckoX staff may look at this company's work until this time. Only the owner sets it.
            $table->timestamp('support_until')->nullable();
            $table->timestamp('delete_requested_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table): void {
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            // The owner may let an engineer approve, return, reopen and share.
            $table->boolean('can_approve')->default(false);
            $table->timestamps();
            $table->primary(['company_id', 'user_id']);
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 16);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['company_id', 'email']);
        });

        Schema::create('company_profiles', function (Blueprint $table): void {
            $table->foreignUuid('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('name_bn')->nullable();
            $table->string('name_en')->nullable();
            $table->string('address_bn', 500)->nullable();
            $table->string('address_en', 500)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email')->nullable();
            $table->string('color', 7)->default('#2A4E45');
            $table->string('report_language', 2)->default('bn');
            $table->string('report_digits', 2)->default('bn');
            $table->boolean('photo_date_stamp')->default(false);
            $table->string('footer', 300)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('seal_path')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
        });

        // Who signs a report: prepared by, checked by, approved by.
        Schema::create('signatories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->string('slot', 16);
            $table->string('name')->nullable();
            $table->string('title')->nullable();
            $table->string('signature_path')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'slot']);
        });
    }

    public function down(): void
    {
        foreach (['signatories', 'company_profiles', 'invitations', 'company_user', 'companies', 'sessions', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
