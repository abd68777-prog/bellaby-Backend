<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where an agent works. Not the scope of the agent's users.
     */
    public function up(): void
    {
        Schema::create('agent_governorate', function (Blueprint $table) {
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('governorate_id')->constrained()->restrictOnDelete();
            $table->primary(['agent_id', 'governorate_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_governorate');
    }
};
