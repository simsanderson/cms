<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One page's own colours and sizes, only where they differ from the site's.
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('design')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('design'));
        }
    }
};
