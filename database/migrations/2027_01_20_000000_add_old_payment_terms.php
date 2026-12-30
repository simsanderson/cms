<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_codes', fn (Blueprint $table) => $table->unsignedSmallInteger('payments')->nullable());
        Schema::table('library_subscriptions', fn (Blueprint $table) => $table->unsignedBigInteger('first_amount')->nullable());
    }

    public function down(): void
    {
        Schema::table('discount_codes', fn (Blueprint $table) => $table->dropColumn('payments'));
        Schema::table('library_subscriptions', fn (Blueprint $table) => $table->dropColumn('first_amount'));
    }
};
