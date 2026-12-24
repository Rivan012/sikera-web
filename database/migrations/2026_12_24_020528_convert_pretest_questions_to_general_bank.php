<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('test_questions')
            ->where('question_type', 'pre_test')
            ->whereNotNull('module_target')
            ->update(['module_target' => null]);
    }

    public function down(): void
    {
        // Pengelompokan module_target lama pada soal Pre-Test tidak dapat dipulihkan otomatis.
    }
};
