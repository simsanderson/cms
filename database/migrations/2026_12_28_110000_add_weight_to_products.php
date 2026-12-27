<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('weight', 8, 2)->nullable(); // ounces
            $table->boolean('media_mail')->default(false);
        });
        Schema::table('product_variants', fn (Blueprint $table) => $table->decimal('weight', 8, 2)->nullable());
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('weight', 8, 2)->nullable();
            $table->boolean('media_mail')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['weight', 'media_mail']));
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('weight'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['weight', 'media_mail']));
    }
};
