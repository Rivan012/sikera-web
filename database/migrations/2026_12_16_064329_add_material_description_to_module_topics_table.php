<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('module_topics', function (Blueprint $table): void {
            $table->text('material_description')->nullable()->after('youtube_video_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('module_topics', function (Blueprint $table): void {
            $table->dropColumn('material_description');
        });
    }
};
