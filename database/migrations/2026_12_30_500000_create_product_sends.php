<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which sites hold a copy of a product, so they can be told when it is taken off sale. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_sends', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connected_site_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'connected_site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_sends');
    }
};
