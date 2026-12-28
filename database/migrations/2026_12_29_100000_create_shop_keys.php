<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('key_hash', 64)->unique();
            $table->string('secret_hash', 64);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        // Sent, with the buyer still to be told once the tracking number is in.
        Schema::table('orders', fn (Blueprint $table) => $table->timestamp('untold_since')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('untold_since'));
        Schema::dropIfExists('shop_keys');
    }
};
