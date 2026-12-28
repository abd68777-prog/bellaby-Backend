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
        Schema::table('security_events', function (Blueprint $table) {
            $table->string('action', 10)->nullable()->after('occurred_at');
            $table->string('note', 1000)->nullable()->after('action');
            $table->foreignId('handled_by')->nullable()->after('note')->constrained('users')->restrictOnDelete();
            $table->foreignId('block_id')->nullable()->after('handled_at')->constrained()->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('security_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('handled_by');
            $table->dropConstrainedForeignId('block_id');
            $table->dropColumn(['action', 'note']);
        });
    }
};
