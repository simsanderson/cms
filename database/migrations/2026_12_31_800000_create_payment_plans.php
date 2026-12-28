<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paying for a program in set monthly payments, which PayPal charges as a subscription. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->unsignedSmallInteger('payments')->nullable();
            $table->unsignedBigInteger('payment_amount')->nullable();
        });

        Schema::create('payment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            // Kept when the account goes, so that the charges can still be stopped.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('count');
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->unsignedSmallInteger('paid')->default(0);
            $table->string('status', 20)->default('pending')->index();
            $table->string('subscription', 50)->nullable();
            $table->boolean('live')->default(false);
            $table->boolean('stop')->default(false);
            $table->timestamp('next_at')->nullable();
            $table->timestamp('missed_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_plans');
        Schema::table('programs', fn (Blueprint $table) => $table->dropColumn(['payments', 'payment_amount']));
    }
};
