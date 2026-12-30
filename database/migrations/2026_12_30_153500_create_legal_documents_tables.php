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
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('category', 30)->index();
            $table->json('parties');
            // Those of its last version.
            $table->unsignedInteger('version');
            $table->date('starts_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            // Without its own it follows the setting.
            $table->unsignedSmallInteger('alert_days')->nullable();
            $table->string('intentional_expiry_reason', 1000)->nullable();
            $table->timestamp('intentionally_expired_at')->nullable();
            $table->foreignId('intentionally_expired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
        });

        Schema::create('legal_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('kind', 10);
            $table->string('reason', 1000);
            $table->foreignUuid('file_upload_id')->unique()->constrained('uploads')->restrictOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['legal_document_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('legal_document_versions');
        Schema::dropIfExists('legal_documents');
    }
};
