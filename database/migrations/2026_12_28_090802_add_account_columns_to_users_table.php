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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('photo_upload_id')->nullable()->after('manager_id')->constrained('uploads')->restrictOnDelete();
            $table->timestamp('last_login_at')->nullable()->after('photo_upload_id');
            $table->string('deactivation_reason', 1000)->nullable()->after('deactivated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_upload_id');
            $table->dropColumn(['last_login_at', 'deactivation_reason']);
        });
    }
};
