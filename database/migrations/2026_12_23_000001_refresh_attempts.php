<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_refresh_tokens', function (Blueprint $table): void {
            // Which try of the app used the token, so the same try may ask again when its answer was lost.
            $table->string('attempt_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_refresh_tokens', fn (Blueprint $table) => $table->dropColumn('attempt_hash'));
    }
};
