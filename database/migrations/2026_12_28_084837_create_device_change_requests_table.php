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
        Schema::create('device_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('device_identifier', 100);
            $table->string('device_name', 100)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->foreignId('old_device_id')->nullable()->constrained('devices')->restrictOnDelete();
            $table->string('note', 1000)->nullable();
            $table->string('status', 10)->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->timestamp('session_issued_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_change_requests');
    }
};
