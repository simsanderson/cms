<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->string('category', 100)->nullable());
        Schema::table('lessons', fn (Blueprint $table) => $table->unsignedSmallInteger('minutes')->nullable());
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn('minutes'));
    }
};
