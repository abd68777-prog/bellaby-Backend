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
        Schema::create('month_closings', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->unique();
            $table->timestamp('closed_at');
            $table->timestamps();
        });

        Schema::create('deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('month', 7)->index();
            // Never negative: a counter-entry is known by `reverses_id`.
            $table->decimal('amount', 12, 2);
            $table->string('source', 20);
            $table->string('reason', 1000);
            $table->unsignedBigInteger('task_id')->nullable();
            $table->foreignId('investigation_id')->nullable()->constrained()->restrictOnDelete();
            // One is reversed once at most.
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('deductions')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();

            $table->index(['user_id', 'month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deductions');
        Schema::dropIfExists('month_closings');
    }
};
