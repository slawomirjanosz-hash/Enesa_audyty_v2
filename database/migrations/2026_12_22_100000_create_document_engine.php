<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('key')->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('document_template_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_template_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('number');
            $t->json('fields');
            $t->string('disk');
            $t->string('path');
            $t->string('sha256', 64);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['document_template_id', 'number']);
        });
        Schema::create('generated_documents', function (Blueprint $t) {
            $t->id();
            $t->string('subject_type');
            $t->unsignedBigInteger('subject_id');
            $t->string('title');
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('generated_document_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('generated_document_id')->constrained()->restrictOnDelete();
            $t->foreignId('document_template_version_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('number');
            $t->json('payload');
            $t->json('missing_fields');
            $t->string('status')->default('queued');
            $t->string('disk');
            $t->string('docx_path')->nullable();
            $t->string('pdf_path')->nullable();
            $t->string('docx_sha256', 64)->nullable();
            $t->string('pdf_sha256', 64)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
            $t->unique(['generated_document_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_document_versions');
        Schema::dropIfExists('generated_documents');
        Schema::dropIfExists('document_template_versions');
        Schema::dropIfExists('document_templates');
    }
};
