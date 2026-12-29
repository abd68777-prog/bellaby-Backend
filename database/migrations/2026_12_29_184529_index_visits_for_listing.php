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
        // The list and the map go by start time, often with a status.
        Schema::table('visits', function (Blueprint $table) {
            $table->index('started_at');
            $table->index(['verification_status', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['started_at']);
            $table->dropIndex(['verification_status', 'started_at']);
        });
    }
};
