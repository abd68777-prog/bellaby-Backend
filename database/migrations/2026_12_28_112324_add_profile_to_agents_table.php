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
        Schema::table('agents', function (Blueprint $table) {
            $table->string('contact_name', 100)->default('');
            $table->string('phone', 20)->default('');
            $table->string('address', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_site')->default(false);
            $table->string('site_phone', 30)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'phone', 'address', 'is_active', 'show_on_site', 'site_phone']);
        });
    }
};
