<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Everything of a company beside the daily logs: money, people, store, contract, schedule, quality and papers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_user', function (Blueprint $table): void {
            // May see and write prices, bills, accounts and wages. Owners and accountants always may.
            $table->boolean('can_money')->default(false);
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });
        Schema::table('photos', function (Blueprint $table): void {
            // A copy with arrows, circles and words. The photo itself is never changed.
            $table->string('marked_path')->nullable();
            $table->unsignedInteger('marked_bytes')->nullable();
            $table->json('marks')->nullable();
        });
        Schema::table('notifications', function (Blueprint $table): void {
            $table->uuid('record_id')->nullable();
        });

        Schema::table('reports', function (Blueprint $table): void {
            // A full monthly report lists the bills. Only people who may see money may open it.
            $table->boolean('has_money')->default(false);
        });

        // One row per paper. App\Modules\Records\Kinds says which fields a kind has.
        Schema::create('records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->unsignedInteger('number');
            $table->string('title', 240);
            $table->string('status', 16);
            $table->date('on_date')->nullable();
            $table->date('due_on')->nullable();
            // Copies of what is in "data", for searching and adding up.
            $table->uuid('party_id')->nullable();
            $table->uuid('item_id')->nullable();
            $table->uuid('ref_id')->nullable();
            $table->decimal('amount', 16, 2)->nullable();
            $table->json('data');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'kind', 'number']);
            $table->index(['company_id', 'kind', 'project_id', 'on_date']);
            $table->index(['company_id', 'kind', 'status', 'due_on']);
            $table->index(['company_id', 'party_id']);
            $table->index('ref_id');
            $table->index('item_id');
        });

        Schema::create('record_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('record_id')->constrained()->cascadeOnDelete();
            $table->string('part', 16);
            $table->unsignedSmallInteger('position');
            $table->uuid('ref_id')->nullable();
            $table->decimal('amount', 16, 2)->nullable();
            $table->json('data');
            $table->timestamps();
            $table->index(['record_id', 'part', 'position']);
            $table->index('ref_id');
        });

        Schema::create('record_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('record_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('mime', 60);
            $table->unsignedInteger('bytes');
            $table->string('path');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('record_id');
        });

        // What a record does to the books. Written again every time the record changes, so sums never drift away from the papers.
        Schema::create('postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('record_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('book', 16);
            $table->date('on_date');
            // The account, party, item or BOQ line that the book is about.
            $table->uuid('subject_id')->nullable();
            $table->string('category', 24)->nullable();
            $table->uuid('phase_id')->nullable();
            $table->decimal('qty', 16, 3)->nullable();
            $table->decimal('amount', 16, 2)->default(0);
            $table->index(['company_id', 'book', 'subject_id', 'on_date']);
            $table->index(['company_id', 'book', 'project_id', 'on_date']);
            $table->index('record_id');
        });

        // Who changed what. Kept for the owner, also after the record is gone.
        Schema::create('record_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('record_id');
            $table->string('kind', 24);
            $table->string('label', 280);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('by_name', 160)->nullable();
            $table->string('action', 16);
            $table->json('changes')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at', 3)->useCurrent();
            $table->index(['record_id', 'created_at']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['record_events', 'postings', 'record_files', 'record_lines', 'records'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('reports', fn (Blueprint $table) => $table->dropColumn('has_money'));
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('record_id'));
        Schema::table('photos', fn (Blueprint $table) => $table->dropColumn(['marked_path', 'marked_bytes', 'marks']));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude']));
        Schema::table('company_user', fn (Blueprint $table) => $table->dropColumn('can_money'));
    }
};
