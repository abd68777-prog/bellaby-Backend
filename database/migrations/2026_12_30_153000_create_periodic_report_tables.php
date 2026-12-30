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
        Schema::create('periodic_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('template_version')->default(1);
            $table->string('department', 30);
            // Whose own report it is. Null for the department's.
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 20);
            $table->date('period_start');
            $table->date('period_end')->index();
            // Null for an optional one, of which there may be several.
            $table->string('mandatory_key', 100)->nullable()->unique();
            $table->string('status', 20)->index();
            $table->timestamp('status_changed_at');
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('deadline_at')->nullable()->index();
            // False for the first of a department, which only gives it targets.
            $table->boolean('counts_in_scores')->default(true);
            $table->timestamp('first_submitted_at')->nullable();
            $table->foreignId('first_submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('current_version')->nullable();
            $table->json('content');
            $table->timestamps();

            $table->index(['department', 'supervisor_id', 'kind', 'period_start'], 'periodic_reports_whose_index');
        });

        Schema::create('periodic_report_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodic_report_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            // What the reports of a quarter and a year add up.
            $table->json('figures');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->boolean('is_complete')->nullable();
            $table->boolean('needs_verification')->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('decision', 40)->nullable();
            $table->text('decision_notes')->nullable();
            $table->text('required_action')->nullable();
            $table->date('required_action_due')->nullable();
            $table->text('admin_decision')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable()->index();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->unique(['periodic_report_id', 'version']);
        });

        Schema::create('report_problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('origin_report_id')->constrained('periodic_reports')->restrictOnDelete();
            $table->string('text', 2000);
            // The report it was closed in. Null while it is open.
            $table->foreignId('closed_in_report_id')->nullable()->constrained('periodic_reports')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('department_requests', function (Blueprint $table) {
            $table->id();
            $table->string('from_department', 30)->index();
            $table->string('to_department', 30);
            $table->foreignId('source_report_id')->constrained('periodic_reports')->restrictOnDelete();
            $table->string('description', 2000);
            $table->date('due_date')->nullable();
            $table->string('status', 20);
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('reject_reason', 1000)->nullable();
            $table->string('completion_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['to_department', 'status']);
        });

        Schema::table('monthly_plans', fn (Blueprint $table) => $table->foreign('source_report_id')->references('id')->on('periodic_reports')->restrictOnDelete());
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('periodic_report_id')->references('id')->on('periodic_reports')->restrictOnDelete();
            $table->foreign('department_request_id')->references('id')->on('department_requests')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['periodic_report_id']);
            $table->dropForeign(['department_request_id']);
        });
        Schema::table('monthly_plans', function (Blueprint $table) {
            $table->dropForeign(['source_report_id']);
            $table->dropIndex('monthly_plans_source_report_id_foreign');
        });
        Schema::dropIfExists('department_requests');
        Schema::dropIfExists('report_problems');
        Schema::dropIfExists('periodic_report_versions');
        Schema::dropIfExists('periodic_reports');
    }
};
