<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Seen by everyone, though only those it is for may buy it.
        Schema::table('products', fn (Blueprint $table) => $table->boolean('show_to_all')->default(false));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('show_to_all'));
    }
};
