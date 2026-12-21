<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The package's `name` holds the contract's `key`; `label` is the Arabic name.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 60)->after('guard_name');
            $table->string('platform', 10)->after('label');
            $table->text('job_description')->nullable()->after('platform');
            $table->boolean('is_system')->default(false)->after('job_description');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('label', 100)->after('guard_name');
            $table->boolean('is_delegable')->default(false)->after('label');
        });

        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->unique(['model_id', 'model_type'], 'model_has_roles_one_role_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->dropUnique('model_has_roles_one_role_unique');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->dropColumn(['label', 'is_delegable']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'platform', 'job_description', 'is_system']);
        });
    }
};
