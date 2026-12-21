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
        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->string('value');
            $table->string('reason', 1000);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->string('lift_reason', 1000)->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['type', 'value', 'lifted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blocks');
    }
};
