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
        // The sum of the open holds, on the row every writer locks already.
        // Locking the holds themselves also locks the gap between them, and two
        // records leaving one place then deadlock.
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->integer('held')->default(0);
        });

        DB::update('UPDATE stock_balances b SET held = (SELECT COALESCE(SUM(h.quantity), 0) FROM stock_holds h WHERE h.location_id = b.location_id AND h.batch_id = b.batch_id AND h.released_at IS NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropColumn('held');
        });
    }
};
