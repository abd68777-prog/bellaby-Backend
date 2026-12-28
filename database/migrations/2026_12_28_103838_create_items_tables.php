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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('sku', 50)->unique();
            $table->string('type', 10)->index();
            $table->string('portfolio', 10)->nullable();
            $table->unsignedInteger('min_stock')->nullable();
            $table->boolean('is_active')->default(true);
            // The product's page on the public website.
            $table->boolean('show_on_site')->default(false);
            $table->string('site_slug', 100)->nullable()->unique();
            $table->text('site_description')->nullable();
            $table->text('site_ingredients')->nullable();
            $table->string('site_age_range', 50)->nullable();
            $table->foreignUuid('image_upload_id')->nullable()->constrained('uploads')->restrictOnDelete();
            $table->text('deactivation_reason')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });

        // Sale prices of products, and unit costs of samples and promotional
        // material. A period ends the day before the next one starts.
        foreach (['item_prices', 'unit_costs'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('item_id')->constrained()->restrictOnDelete();
                $table->decimal('amount', 12, 2);
                $table->date('starts_on');
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();

                $table->unique(['item_id', 'starts_on']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unit_costs');
        Schema::dropIfExists('item_prices');
        Schema::dropIfExists('items');
    }
};
