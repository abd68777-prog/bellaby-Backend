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
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        // The countries are fixed: there is no endpoint that adds one.
        DB::table('countries')->insert(['name' => 'سوريا', 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('class', 1);
            $table->timestamps();

            $table->unique(['country_id', 'name']);
        });

        Schema::table('governorates', function (Blueprint $table) {
            $table->foreignId('region_id')->after('id')->constrained()->restrictOnDelete();
        });

        // The region a governorate counts in, from a month on. A move starts
        // with the next month, so reports of a month keep the region it had.
        Schema::create('governorate_regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('governorate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->char('effective_month', 7);

            $table->unique(['governorate_id', 'effective_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('governorate_regions');

        Schema::table('governorates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('region_id');
        });

        Schema::dropIfExists('regions');
        Schema::dropIfExists('countries');
    }
};
