<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_topic_videos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_topic_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('youtube_video_id', 32);
            $table->string('position', 10);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $legacyPdfTopicsWithVideo = DB::table('module_topics')
            ->whereNotNull('pdf_path')
            ->where('pdf_path', '!=', '')
            ->whereNotNull('youtube_video_id')
            ->where('youtube_video_id', '!=', '')
            ->get(['id', 'youtube_video_id', 'material_description']);

        $now = now();
        foreach ($legacyPdfTopicsWithVideo as $topic) {
            DB::table('module_topic_videos')->insert([
                'module_topic_id' => $topic->id,
                'youtube_video_id' => $topic->youtube_video_id,
                'position' => 'end',
                'description' => $topic->material_description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('module_topic_videos');
    }
};
