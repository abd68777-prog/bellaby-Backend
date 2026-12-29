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
        // The contract answers with a code and a note, and always with where
        // the point is: the app takes its location when it adds one.
        Schema::table('visit_points', function (Blueprint $table) {
            $table->string('disabled_reason', 20)->nullable()->change();
            $table->string('disabled_note', 1000)->nullable();
            $table->decimal('lat', 10, 7)->nullable(false)->change();
            $table->decimal('lng', 10, 7)->nullable(false)->change();
            $table->decimal('accuracy_m', 8, 2)->nullable(false)->change();
            $table->boolean('is_mock')->default(false);
        });

        // Only what visit points read so far. The app's sync (BE-37) and the
        // visit screens (BE-34) add the rest.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('visit_point_id')->constrained()->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('next_action', 1000)->nullable();
            $table->string('verification_status', 20);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->timestamps();

            $table->index(['visit_point_id', 'verification_status', 'started_at']);
            $table->index(['rep_id', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visits');

        Schema::table('visit_points', function (Blueprint $table) {
            $table->dropColumn(['disabled_note', 'is_mock']);
            $table->string('disabled_reason', 1000)->nullable()->change();
            $table->decimal('lat', 10, 7)->nullable()->change();
            $table->decimal('lng', 10, 7)->nullable()->change();
            $table->decimal('accuracy_m', 8, 2)->nullable()->change();
        });
    }
};
