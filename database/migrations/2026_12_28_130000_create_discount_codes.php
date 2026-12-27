<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->unsignedBigInteger('minimum')->nullable();
            $table->unsignedInteger('most_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->date('ends')->nullable();
            $table->boolean('active')->default(true);
            $table->json('products')->nullable(); // empty: everything
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('discount')->default(0);
            $table->string('code', 40)->nullable();
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->unsignedBigInteger('discount')->default(0));
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['discount', 'code']));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('discount'));
        Schema::dropIfExists('discount_codes');
    }
};
