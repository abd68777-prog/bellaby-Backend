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
        Schema::table('department_requests', function (Blueprint $table) {
            // What was said when it was accepted or rejected.
            $table->string('reply', 1000)->nullable()->after('handled_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('department_requests', function (Blueprint $table) {
            $table->dropColumn('reply');
        });
    }
};
