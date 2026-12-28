<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A member level can be joined, free or for a price, for a set time or for good. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_levels', function (Blueprint $table) {
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedSmallInteger('months')->nullable();
            $table->string('about', 1000)->nullable();
        });

        Schema::table('enrollments', fn (Blueprint $table) => $table->foreignId('member_level_id')->nullable()->constrained()->cascadeOnDelete());
        Schema::table('order_items', fn (Blueprint $table) => $table->foreignId('member_level_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        foreach (['enrollments', 'order_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('member_level_id'));
        }

        Schema::table('member_levels', fn (Blueprint $table) => $table->dropColumn(['price', 'months', 'about']));
    }
};
