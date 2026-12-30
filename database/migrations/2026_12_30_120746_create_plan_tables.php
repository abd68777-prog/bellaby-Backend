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
        Schema::create('monthly_plans', function (Blueprint $table) {
            $table->id();
            $table->string('department', 30);
            $table->char('month', 7);
            // The periodic reports come with BE-44, and the foreign key with them.
            $table->unsignedBigInteger('source_report_id')->nullable();
            $table->timestamps();

            $table->unique(['department', 'month']);
        });

        Schema::create('plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_plan_id')->constrained()->restrictOnDelete();
            // Numbered when it is approved.
            $table->unsignedInteger('version')->nullable();
            $table->string('status', 20)->index();
            $table->string('reason', 1000)->nullable();
            // Null for the plan as it was first approved: nobody asked to revise it.
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['monthly_plan_id', 'version']);
        });

        // What a target is about. It keeps its id in every version.
        Schema::create('plan_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_plan_id')->constrained()->restrictOnDelete();
            $table->string('metric', 30);
            $table->foreignId('region_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('visit_point_type_id')->nullable()->constrained('list_entries')->restrictOnDelete();
            $table->foreignId('specialty_id')->nullable()->constrained('list_entries')->restrictOnDelete();
        });

        Schema::create('plan_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_row_id')->constrained()->restrictOnDelete();
            // Zero for a row that the version removes.
            $table->decimal('target', 14, 2);

            $table->unique(['plan_version_id', 'plan_row_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_targets');
        Schema::dropIfExists('plan_rows');
        Schema::dropIfExists('plan_versions');
        Schema::dropIfExists('monthly_plans');
    }
};
