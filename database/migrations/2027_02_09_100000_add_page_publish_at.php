<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a page still being kept back is to be published.
        Schema::table('pages', fn (Blueprint $table) => $table->timestamp('publish_at')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('publish_at'));
    }
};
