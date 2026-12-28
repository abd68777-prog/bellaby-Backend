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
        // Where stock is kept. Warehouses are added by name; a representative
        // and an agent get theirs with their account, and take its name.
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->index();
            $table->string('name', 100)->nullable()->unique();
            // Stock that ever moved keeps its place, and so its holder.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('batch_no', 100);
            $table->date('expiry_date')->index();
            $table->string('status', 10)->default('ACTIVE');
            $table->timestamps();

            $table->unique(['item_id', 'batch_no']);
        });

        // The ledger: rows are added, never changed or removed.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->integer('quantity');
            $table->string('kind', 30)->index();
            $table->string('ref_type', 30);
            $table->unsignedBigInteger('ref_id');
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('received_at');

            $table->index(['ref_type', 'ref_id']);
        });

        // What the ledger adds up to, one row per place and batch, to lock.
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('on_hand')->default(0);

            $table->unique(['location_id', 'batch_id']);
        });

        // Stock that is still in its place but not available: sent and not
        // received, or reported damaged and not decided.
        Schema::create('stock_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->integer('quantity');
            $table->string('ref_type', 30);
            $table->unsignedBigInteger('ref_id');
            $table->timestamp('held_at');
            $table->timestamp('released_at')->nullable();

            $table->index(['location_id', 'batch_id', 'released_at']);
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::create('stock_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('expected');
            $table->integer('actual');
            $table->string('source', 30);
            $table->string('ref_type', 30);
            $table->unsignedBigInteger('ref_id');
            // The flags have no table yet (BE-39).
            $table->unsignedBigInteger('flag_id')->nullable();
            $table->timestamp('created_at')->index();
        });

        $now = now();

        DB::table('locations')->insertUsing(
            ['type', 'user_id', 'is_active', 'created_at', 'updated_at'],
            DB::table('users')->where('type', 'REP')->selectRaw("'REP', id, deactivated_at IS NULL, ?, ?", [$now, $now]),
        );
        DB::table('locations')->insertUsing(
            ['type', 'agent_id', 'created_at', 'updated_at'],
            DB::table('agents')->selectRaw("'AGENT', id, ?, ?", [$now, $now]),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['stock_discrepancies', 'stock_holds', 'stock_balances', 'stock_movements', 'batches', 'locations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
