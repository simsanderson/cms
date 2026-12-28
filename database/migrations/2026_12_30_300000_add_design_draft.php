<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A change to one page's design can wait until it is published. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('design_draft')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('design_draft'));
        }
    }
};
