<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A month has its row before it is closed: the row is what is locked.
        Schema::table('month_closings', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->change();
        });

        // Made when the month ends, to keep who was rated and by which role.
        // The rest is filled when the month is closed.
        Schema::create('monthly_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->string('role_key', 50);
            $table->string('status', 20);
            $table->decimal('total', 6, 2)->nullable();
            $table->json('kpis')->nullable();
            $table->foreignId('comparison_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('comparison_group_name', 100)->nullable();
            $table->decimal('agent_coefficient', 3, 2)->nullable();
            $table->boolean('has_deduction')->default(false);
            $table->boolean('has_manual_item');
            $table->unsignedInteger('rank')->nullable();
            $table->timestamps();

            $table->unique(['month', 'user_id']);
        });

        Schema::create('manual_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->string('score', 3);
            $table->string('note', 1000)->nullable();
            $table->foreignId('rated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('rated_at');
            $table->timestamps();

            $table->unique(['month', 'user_id']);
        });

        Schema::create('monthly_customer_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('deliveries_count');
            $table->unsignedInteger('items_count');
            $table->decimal('total', 5, 2);
            $table->timestamps();

            $table->unique(['month', 'customer_id']);
        });

        Schema::create('month_winners', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->index();
            $table->string('kind', 10);
            $table->foreignId('comparison_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('comparison_group_name', 100)->nullable();
            // A user or a customer, by the kind.
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('low_stock_days', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->unsignedInteger('items_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('low_stock_days');
        Schema::dropIfExists('month_winners');
        Schema::dropIfExists('monthly_customer_scores');
        Schema::dropIfExists('manual_ratings');
        Schema::dropIfExists('monthly_scores');

        DB::table('month_closings')->whereNull('closed_at')->delete();
        Schema::table('month_closings', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable(false)->change();
        });
    }
};
