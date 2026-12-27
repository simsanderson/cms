<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money is whole units of the smallest coin (cents), so sums never drift.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category', 100)->nullable();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body')->nullable();
            $table->string('kind', 20)->default('physical');
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('was_price')->nullable();
            $table->string('sku', 100)->nullable();
            $table->unsignedInteger('stock')->nullable(); // empty: no limit
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->json('pictures')->nullable();
            $table->foreignId('file_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->json('translations')->nullable();
            $table->longText('search_text')->nullable();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->unsignedBigInteger('price')->nullable(); // empty: the product's
            $table->string('sku', 100)->nullable();
            $table->unsignedInteger('stock')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
