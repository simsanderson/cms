<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('answers')->nullable();
            $table->string('number', 60)->nullable()->unique();
        });

        // The last number given in each count, so one is never handed out twice.
        Schema::create('member_counters', function (Blueprint $table) {
            $table->string('scope', 190)->primary();
            $table->unsignedBigInteger('last');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_counters');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn(['answers', 'number']);
        });
    }
};
