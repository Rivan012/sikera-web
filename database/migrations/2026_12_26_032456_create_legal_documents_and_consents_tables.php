<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 50)->unique();
            $table->string('title', 255);
            $table->string('version', 50)->default('1.0');
            $table->text('description')->nullable();
            $table->string('pdf_path', 500);
            $table->string('pdf_original_name', 255);
            $table->unsignedBigInteger('pdf_size')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('user_legal_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_document_id')->constrained('legal_documents')->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('document_version', 50);
            $table->timestamp('agreed_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'legal_document_id'], 'user_legal_consents_user_doc_unique');
            $table->index(['user_id', 'document_type'], 'user_legal_consents_user_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_legal_consents');
        Schema::dropIfExists('legal_documents');
    }
};
