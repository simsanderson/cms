<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Header buttons are menu links that also have a look.
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('style', 10)->default('solid');
            $table->string('color', 10)->default('amber');
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('message');
            $table->string('link_url', 500)->nullable();
            $table->string('link_label', 100)->nullable();
            $table->string('place', 10);
            $table->string('color', 10);
            $table->string('audience', 10);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn(['style', 'color']));
    }
};
