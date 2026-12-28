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
        Schema::create('list_entries', function (Blueprint $table) {
            $table->id();
            $table->string('list_key', 30);
            $table->string('name', 150);
            // `order` in the contract.
            $table->unsignedInteger('position');
            $table->boolean('is_active')->default(true);
            // Set for the entries that the system relies on.
            $table->string('system_key', 30)->nullable();
            $table->timestamps();

            $table->unique(['list_key', 'name']);
            $table->unique(['list_key', 'system_key']);
        });

        // Lines of a suspended batch take this reason: the system needs it.
        foreach (['return_reasons', 'agent_return_reasons'] as $listKey) {
            DB::table('list_entries')->insert([
                'list_key' => $listKey,
                'name' => 'سحب دفعة',
                'position' => 1,
                'system_key' => 'BATCH_RECALL',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('list_entries');
    }
};
