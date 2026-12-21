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
        Schema::create('uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('purpose', 30);
            // Kept per file, so changing the storage leaves older files readable.
            $table->string('disk', 20);
            $table->string('path');
            $table->string('thumbnail_path')->nullable();
            $table->string('name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->uuid('visit_client_uuid')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
