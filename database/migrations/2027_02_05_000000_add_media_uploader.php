<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who brought each file in, so someone without the whole library can only use their own. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('user_id'));
    }
};
