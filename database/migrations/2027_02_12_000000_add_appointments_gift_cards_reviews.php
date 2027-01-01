<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->text('description')->nullable();
            $table->string('place', 200)->nullable();
            $table->unsignedSmallInteger('minutes')->default(60);
            $table->unsignedSmallInteger('gap')->default(0);
            // Day of the week, 0 Sunday, to the times open that day as typed.
            $table->json('hours')->nullable();
            $table->string('timezone', 60);
            $table->unsignedSmallInteger('days_ahead')->default(30);
            $table->unsignedSmallInteger('notice_hours')->default(24);
            $table->text('days_off')->nullable();
            $table->boolean('members')->default(false);
            $table->boolean('shared')->default(true);
            $table->boolean('published')->default(true);
            $table->json('notify')->nullable();
            $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable();
            $table->string('language', 10);
            $table->string('token', 40)->unique();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance');
            $table->string('currency', 3);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->boolean('void')->default(false);
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('gift_code', 24)->nullable();
            $table->unsignedBigInteger('gift_amount')->default(0);
            $table->boolean('gift_taken')->default(false);
        });
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('stars');
            $table->text('body')->nullable();
            $table->boolean('approved')->default(false);
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['gift_code', 'gift_amount', 'gift_taken']));
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('appointment_types');
    }
};
