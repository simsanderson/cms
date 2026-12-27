<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('taxable')->default(true));
        Schema::table('order_items', fn (Blueprint $table) => $table->boolean('taxable')->default(true));
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('tax')->default(0);
            $table->string('tax_name', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('taxable'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('taxable'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['tax', 'tax_name']));
    }
};
