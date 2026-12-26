<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_topic_videos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('order_index')->default(1)->after('description');
        });

        Schema::table('module_topic_videos', function (Blueprint $table): void {
            $table->index(['module_topic_id', 'order_index'], 'module_topic_videos_topic_order_index');
        });

        Schema::table('module_topic_videos', function (Blueprint $table): void {
            $table->dropUnique('module_topic_videos_module_topic_id_unique');
        });
    }

    public function down(): void
    {
        $seenTopicIds = [];
        $duplicateIds = [];

        $rows = DB::table('module_topic_videos')
            ->orderBy('module_topic_id')
            ->orderBy('order_index')
            ->orderBy('id')
            ->get(['id', 'module_topic_id']);

        foreach ($rows as $row) {
            if (isset($seenTopicIds[$row->module_topic_id])) {
                $duplicateIds[] = $row->id;
            } else {
                $seenTopicIds[$row->module_topic_id] = true;
            }
        }

        if ($duplicateIds !== []) {
            DB::table('module_topic_videos')->whereIn('id', $duplicateIds)->delete();
        }

        Schema::table('module_topic_videos', function (Blueprint $table): void {
            $table->unique('module_topic_id', 'module_topic_videos_module_topic_id_unique');
        });

        Schema::table('module_topic_videos', function (Blueprint $table): void {
            $table->dropIndex('module_topic_videos_topic_order_index');
            $table->dropColumn('order_index');
        });
    }
};
