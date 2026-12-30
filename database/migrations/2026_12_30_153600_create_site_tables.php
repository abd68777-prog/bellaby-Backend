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
        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 20)->unique();
            $table->string('title', 200);
            $table->json('sections');
            $table->string('seo_title', 200)->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('updated_at');
        });

        Schema::create('site_page_images', function (Blueprint $table) {
            $table->foreignId('site_page_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('position');

            $table->primary(['site_page_id', 'upload_id']);
        });

        Schema::create('site_page_items', function (Blueprint $table) {
            $table->foreignId('site_page_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('position');

            $table->primary(['site_page_id', 'item_id']);
        });

        Schema::create('site_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->string('type', 20)->index();
            $table->text('message');
            $table->string('status', 10);
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('handling_note', 1000)->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['status', 'created_at']);
        });

        // The two pages there are. IT fills them.
        foreach (['home' => 'الرئيسية', 'about' => 'من نحن'] as $slug => $title) {
            DB::table('site_pages')->insert(['slug' => $slug, 'title' => $title, 'sections' => '[]', 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('site_messages');
        Schema::dropIfExists('site_page_items');
        Schema::dropIfExists('site_page_images');
        Schema::dropIfExists('site_pages');
    }
};
