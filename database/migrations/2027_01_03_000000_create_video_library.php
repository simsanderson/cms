<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The video library, its subscriptions, and what else opens it. */
return new class extends Migration
{
    private const SOLD = ['programs', 'courses', 'member_levels', 'products'];

    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->text('body')->nullable();
            $table->string('speaker', 120)->nullable()->index();
            $table->string('topic', 120)->nullable()->index();
            $table->string('video_url', 500)->nullable();
            $table->foreignId('video_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('image_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->json('translations')->nullable();
            $table->text('search_text')->nullable();
            $table->timestamps();
        });

        Schema::create('library_subscriptions', function (Blueprint $table) {
            $table->id();
            // Kept when the account goes, so that the charges can still be stopped.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('every', 5);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('subscription', 50);
            $table->boolean('live')->default(false);
            $table->string('status', 20)->default('pending')->index();
            $table->boolean('stop')->default(false);
            $table->timestamp('paid_until')->nullable();
            $table->timestamp('next_at')->nullable();
            $table->timestamp('missed_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('course_finishes', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->timestamp('finished_at')->useCurrent();
            $table->primary(['user_id', 'course_id']);
        });

        foreach (self::SOLD as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('library')->default(false);
                // Months the library stays open afterwards. 0 closes it then; empty keeps it for good.
                $table->unsignedSmallInteger('library_months')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::SOLD as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['library', 'library_months']));
        }

        Schema::dropIfExists('course_finishes');
        Schema::dropIfExists('library_subscriptions');
        Schema::dropIfExists('videos');
    }
};
