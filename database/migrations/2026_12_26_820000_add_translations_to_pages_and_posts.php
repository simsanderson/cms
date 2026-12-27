<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Plain text holding JSON: MySQL can run out of sorting memory over its own JSON columns.
    public function up(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->longText('translations')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('translations'));
        }
    }
};
