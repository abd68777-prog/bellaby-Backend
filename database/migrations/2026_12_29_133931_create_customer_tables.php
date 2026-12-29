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
        // The places representatives visit. Their endpoints come with BE-33.
        Schema::create('visit_points', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('type_id')->constrained('list_entries')->restrictOnDelete();
            $table->foreignId('specialty_id')->nullable()->constrained('list_entries')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('normalized_name', 150);
            $table->string('phone', 20)->nullable();
            $table->foreignId('governorate_id')->constrained()->restrictOnDelete();
            $table->string('address', 500)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->string('status', 20);
            $table->string('review_state', 20);
            $table->foreignId('merged_into_id')->nullable()->constrained('visit_points')->restrictOnDelete();
            $table->string('disabled_reason', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['governorate_id', 'status']);
        });

        // The pharmacies an agent sells to. The delivery dates are kept by BE-30.
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('normalized_name', 150);
            $table->foreignId('governorate_id')->constrained()->restrictOnDelete();
            $table->string('phone', 20);
            $table->string('address', 500);
            // A visit point is one customer at most.
            $table->foreignId('visit_point_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('first_delivery_at')->nullable();
            $table->timestamp('last_delivery_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['agent_id', 'normalized_name']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('visit_points');
    }
};
