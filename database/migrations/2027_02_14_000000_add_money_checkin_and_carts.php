<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each repeating payment as it arrives, which PayPal only tells of for about a year.
        Schema::create('money_received', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('kind', 10);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('email', 200)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->timestamp('received_at')->index();
        });
        Schema::table('event_signups', fn (Blueprint $table) => $table->timestamp('checked_in_at')->nullable());
        Schema::create('saved_carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('items');
            $table->timestamp('changed_at')->index();
            $table->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_carts');
        Schema::table('event_signups', fn (Blueprint $table) => $table->dropColumn('checked_in_at'));
        Schema::dropIfExists('money_received');
    }
};
