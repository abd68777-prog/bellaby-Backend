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
        // Stock reported damaged. It is held where it is until decided.
        Schema::create('damage_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->foreignId('reason_id')->constrained('list_entries')->restrictOnDelete();
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
            $table->string('responsibility', 20)->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::create('damage_report_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('damage_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');

            $table->unique(['damage_report_id', 'batch_id']);
        });

        // A photo belongs to one report.
        Schema::create('damage_report_attachments', function (Blueprint $table) {
            $table->foreignId('damage_report_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['damage_report_id', 'upload_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('damage_report_attachments');
        Schema::dropIfExists('damage_report_lines');
        Schema::dropIfExists('damage_reports');
    }
};
