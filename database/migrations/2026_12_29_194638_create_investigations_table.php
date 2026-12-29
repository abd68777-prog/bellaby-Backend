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
        Schema::create('investigations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_user_id')->constrained('users')->restrictOnDelete();
            // A flag opens one file at most.
            $table->foreignId('opened_from_flag_id')->nullable()->unique()->constrained('flags')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('status', 30);
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investigations');
    }
};
