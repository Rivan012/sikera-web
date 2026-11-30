<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_topics', function (Blueprint $table): void {
            $table->string('pptx_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('module_topics', function (Blueprint $table): void {
            $table->dropColumn('pptx_path');
        });
    }
};
