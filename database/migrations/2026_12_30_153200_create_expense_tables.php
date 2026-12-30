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
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('kind', 20);
            $table->boolean('is_active')->default(true);
            // Set for the categories that the system relies on.
            $table->string('system_key', 30)->nullable()->unique();
            // The month it was added in. Null for one that every month has.
            $table->char('first_month', 7)->nullable();
            $table->timestamps();
        });

        foreach ([['عينات ومواد', 'COMPUTED', 'SAMPLES'], ['المواصلات', 'ENTERED', 'TRANSPORT']] as [$name, $kind, $systemKey]) {
            DB::table('expense_categories')->insert([
                'name' => $name,
                'kind' => $kind,
                'system_key' => $systemKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7);
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            // Null once it is taken back.
            $table->decimal('amount', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['month', 'expense_category_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7);
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            // Null for what the system worked out when the month was closed.
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('entered_at')->nullable();
            // Whether the month was closed with it.
            $table->boolean('is_final')->default(false);
            $table->timestamps();

            $table->unique(['month', 'expense_category_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('expense_categories');
    }
};
