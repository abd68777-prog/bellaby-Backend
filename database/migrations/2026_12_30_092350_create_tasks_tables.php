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
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 10);
            $table->string('source', 20);
            $table->string('status', 20);
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('due_at')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('overdue_settled_at')->nullable();
            // Neither has a table yet.
            $table->unsignedBigInteger('department_request_id')->nullable()->index();
            $table->unsignedBigInteger('periodic_report_id')->nullable()->index();
            $table->timestamps();

            $table->index(['assignee_id', 'due_at']);
            $table->index(['assigned_by', 'due_at']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('task_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('submitted_at');
            $table->string('decision', 10)->nullable();
            $table->string('reject_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
        });

        Schema::create('task_reassignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 1000);
            // When it was due from the one it was taken from.
            $table->timestamp('previous_due_at');
            $table->foreignId('reassigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['from_id', 'created_at']);
        });

        Schema::create('task_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->restrictOnDelete();
            // Whom the decision was about: the task may be reassigned after it.
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->string('reason', 1000);
            $table->foreignId('deduction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::table('tasks', function (Blueprint $table) {
            // The last decision about the present assignee.
            $table->foreignId('resolution_id')->nullable()->after('overdue_settled_at')->constrained('task_resolutions')->restrictOnDelete();
        });

        Schema::create('task_attachments', function (Blueprint $table) {
            $table->foreignId('task_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['task_id', 'upload_id']);
        });

        Schema::create('task_submission_attachments', function (Blueprint $table) {
            $table->foreignId('task_submission_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['task_submission_id', 'upload_id']);
        });

        Schema::table('deductions', function (Blueprint $table) {
            $table->foreign('task_id')->references('id')->on('tasks')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deductions', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropIndex('deductions_task_id_foreign');
        });
        Schema::dropIfExists('task_submission_attachments');
        Schema::dropIfExists('task_attachments');
        Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('resolution_id'));
        Schema::dropIfExists('task_resolutions');
        Schema::dropIfExists('task_reassignments');
        Schema::dropIfExists('task_submissions');
        Schema::dropIfExists('tasks');
    }
};
