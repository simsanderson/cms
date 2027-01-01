<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What search engines and shared links show, where the page's own words are not what is wanted.
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('search_title', 70)->nullable();
                $table->string('search_description', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['search_title', 'search_description']));
        }
    }
};
