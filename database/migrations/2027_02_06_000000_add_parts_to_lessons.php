<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The heading a lesson sits under; lessons in a row with the same one make a part.
    public function up(): void
    {
        Schema::table('lessons', fn (Blueprint $table) => $table->string('part', 200)->nullable());
    }

    public function down(): void
    {
        Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn('part'));
    }
};
