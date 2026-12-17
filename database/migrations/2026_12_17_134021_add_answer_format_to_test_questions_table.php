<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_questions', function (Blueprint $table): void {
            $table->string('answer_format', 24)->default('multiple_choice')->after('question_type');
            $table->string('correct_answer')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('test_questions')->whereNull('correct_answer')->update(['correct_answer' => 'A']);

        Schema::table('test_questions', function (Blueprint $table): void {
            $table->string('correct_answer')->nullable(false)->change();
            $table->dropColumn('answer_format');
        });
    }
};
