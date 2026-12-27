<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where a copy came from, and what it cost there, so this site's own price can be told apart.
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('source_site_id')->nullable()->constrained('connected_sites')->nullOnDelete();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_price')->nullable();
            $table->unsignedBigInteger('source_was_price')->nullable();
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_price')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_site_id');
            $table->dropColumn(['source_id', 'source_price', 'source_was_price']);
        });
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn(['source_id', 'source_price']));
    }
};
