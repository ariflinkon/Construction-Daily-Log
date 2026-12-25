<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row: the look of the software itself, chosen on geckox.net. It belongs to no company. See App\Support\Brand. */
    public function up(): void
    {
        Schema::create('brand_looks', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('look');
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_looks');
    }
};
