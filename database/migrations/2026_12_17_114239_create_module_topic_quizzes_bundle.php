<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_topic_quizzes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_topic_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('position', 10);
            $table->timestamps();
        });

        Schema::create('module_topic_quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_topic_quiz_id')->constrained()->cascadeOnDelete();
            $table->text('question_text');
            $table->json('options');
            $table->string('correct_answer', 1);
            $table->text('explanation')->nullable();
            $table->unsignedSmallInteger('order_index');
            $table->timestamps();
            $table->unique(['module_topic_quiz_id', 'order_index'], 'topic_quiz_question_order_unique');
        });

        Schema::create('module_topic_quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_topic_quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('answers');
            $table->unsignedSmallInteger('correct_answers');
            $table->unsignedSmallInteger('total_questions');
            $table->unsignedTinyInteger('score');
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->index(['module_topic_quiz_id', 'user_id', 'submitted_at'], 'topic_quiz_attempt_history_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_topic_quiz_attempts');
        Schema::dropIfExists('module_topic_quiz_questions');
        Schema::dropIfExists('module_topic_quizzes');
    }
};
