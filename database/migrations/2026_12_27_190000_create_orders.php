<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // The buyer's own way back to their order, without an account.
            $table->string('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->json('address')->nullable();
            $table->string('language', 10);
            $table->string('status', 20)->default('waiting')->index();
            $table->string('currency', 3);
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('shipping')->default(0);
            $table->string('shipping_name', 150)->nullable();
            $table->unsignedBigInteger('total');
            $table->string('paypal_order', 64)->nullable();
            $table->string('capture', 64)->nullable();
            $table->boolean('live')->default(false);
            $table->boolean('stock_taken')->default(false);
            $table->string('tracking', 200)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        // What was bought is copied here, so the order still reads true after the product changes.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('title');
            $table->string('choice', 150)->nullable();
            $table->string('sku', 100)->nullable();
            $table->string('kind', 20);
            $table->foreignId('file_id')->nullable()->constrained('media')->nullOnDelete();
            $table->unsignedBigInteger('price');
            $table->unsignedInteger('quantity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
