<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Events, once or repeating, and who has signed up for which date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('excerpt', 500)->nullable();
            $table->text('body')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            // Kept in UTC; the zone says what the clock there reads, summer time and all.
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->string('timezone', 64);
            $table->boolean('all_day')->default(false);
            $table->string('repeats', 20)->nullable();
            $table->date('repeat_until')->nullable();
            $table->json('skipped')->nullable();
            $table->string('place', 200)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('online_url', 500)->nullable();
            $table->string('audience', 20)->default('all');
            $table->boolean('published')->default(false);
            $table->boolean('signup')->default(false);
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedSmallInteger('party')->default(10);
            $table->json('notify')->nullable();
            $table->text('notify_emails')->nullable();
            $table->json('translations')->nullable();
            $table->text('search_text')->nullable();
            $table->timestamps();
        });

        Schema::create('event_signups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 255);
            $table->unsignedSmallInteger('people')->default(1);
            $table->string('note', 1000)->nullable();
            $table->dateTime('starts_at');
            $table->string('language', 10);
            $table->string('token', 40)->unique();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'starts_at', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_signups');
        Schema::dropIfExists('events');
    }
};
