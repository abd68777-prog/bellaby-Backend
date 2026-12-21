<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Web users sign in through Clerk and representatives with a one-time
     * code, so no password is ever stored.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'password', 'remember_token']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('type', 10)->default('WEB')->after('name');
            $table->string('email')->nullable()->change();
            $table->string('phone', 16)->nullable()->unique()->after('email');
            // Clerk identifiers differ by letter case.
            $table->string('clerk_user_id')->charset('ascii')->collation('ascii_bin')->nullable()->unique()->after('phone');
            $table->timestamp('deactivated_at')->nullable()->after('clerk_user_id');
        });

        Schema::dropIfExists('password_reset_tokens');
    }

    /**
     * Passwords cannot be recovered: their columns come back empty.
     */
    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['type', 'phone', 'clerk_user_id', 'deactivated_at']);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
        });
    }
};
